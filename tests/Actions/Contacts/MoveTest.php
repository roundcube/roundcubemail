<?php

namespace Roundcube\Tests\Actions\Contacts;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputJsonMock;

/**
 * Test class to test rcmail_action_contacts_move
 */
class MoveTest extends ActionTestCase
{
    /**
     * Test moving of a single contact
     */
    public function test_move_contact()
    {
        $action = new \rcmail_action_contacts_move();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'contacts', 'move');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        self::initDB('contacts');

        $db = \rcmail::get_instance()->get_dbh();
        $query = $db->query('SELECT * FROM `collected_addresses` WHERE `email` = ?', 'test@collected.eu');
        $contact = $db->fetch_assoc($query);
        $cid = $contact['address_id'];

        $_POST = ['_cid' => $cid, '_to' => '0', '_source' => \rcube_addressbook::TYPE_RECIPIENT];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('move', $result['action']);
        $this->assertSame(1, $result['env']['pagecount']);
        $this->assertTrue(str_contains($result['exec'], 'this.display_message("Successfully moved 1 contacts.","confirmation",0);'));
        $this->assertTrue(str_contains($result['exec'], 'this.set_rowcount("Contacts 1 to 1 of 1");'));

        $query = $db->query('SELECT * FROM `contacts` WHERE `email` = ?', 'test@collected.eu');
        $result = $db->fetch_assoc($query);

        $this->assertTrue(!empty($result));

        $query = $db->query('SELECT * FROM `collected_addresses` WHERE `email` = ?', 'test@collected.eu');
        $result = $db->fetch_assoc($query);

        $this->assertTrue(empty($result));
    }

    /**
     * Test moving multiple contacts when some of them cannot be copied
     */
    public function test_move_contacts_not_copied()
    {
        self::initDB('contacts');

        $refuse = static function ($args) {
            $args['abort'] = $args['record']['email'] == 'refused@collected.eu';
            return $args;
        };

        $plugins = \rcmail::get_instance()->plugins;
        $plugins->register_hook('contact_create', $refuse);

        try {
            // the second one already exists in the target addressbook
            $exec = $this->moveCollected(['test@collected.eu', 'johndoe@example.org', 'refused@collected.eu']);
        } finally {
            $plugins->unregister_hook('contact_create', $refuse);
        }

        $this->assertStringContainsString('this.display_message("Successfully moved 1 contacts.","confirmation",0);', $exec);
        $this->assertStringContainsString('this.display_message("2 contacts were not moved, because they already exist there or could not be copied.","warning",0);', $exec);
        $this->assertStringContainsString('this.list_contacts();', $exec);

        $this->assertSame(['johndoe@example.org', 'refused@collected.eu', 'target@collected.com'], $this->emails('collected_addresses'));
        $this->assertContains('test@collected.eu', $this->emails('contacts'));
    }

    /**
     * Test moving a contact to a group
     */
    public function test_move_contact_to_group()
    {
        self::initDB('contacts');

        $db = \rcmail::get_instance()->get_dbh();
        $group = $db->fetch_assoc($db->query('SELECT `contactgroup_id` FROM `contactgroups` WHERE `name` = ?', 'test-group'));
        $group_id = $group['contactgroup_id'];

        // Contact that already exists in the target addressbook, it's only added to the group
        $exec = $this->moveCollected(['johndoe@example.org'], $group_id);

        $this->assertStringContainsString('this.display_message("Successfully added the contacts to this group.","confirmation",0);', $exec);
        $this->assertStringContainsString('this.display_message("1 contacts were not moved, because they already exist there or could not be copied.","warning",0);', $exec);
        $this->assertContains('johndoe@example.org', $this->emails('collected_addresses'));

        $exec = $this->moveCollected(['test@collected.eu'], $group_id);

        $this->assertStringContainsString('this.display_message("Successfully moved 1 contacts.","confirmation",0);', $exec);
        $this->assertStringNotContainsString('not moved', $exec);
        $this->assertNotContains('test@collected.eu', $this->emails('collected_addresses'));

        $query = $db->query('SELECT count(*) AS cnt FROM `contactgroupmembers` WHERE `contactgroup_id` = ?', $group_id);
        $result = $db->fetch_assoc($query);

        $this->assertSame(2, (int) $result['cnt']);
    }

    /**
     * Move collected recipients (created if needed) to the personal addressbook
     */
    private function moveCollected(array $emails, $group_id = '')
    {
        $source = \rcmail::get_instance()->get_address_book(\rcube_addressbook::TYPE_RECIPIENT);
        $cids = [];

        foreach ($emails as $email) {
            $record = $source->search('email', $email, 1)->first();
            $cids[] = $record ? $record['ID'] : $source->insert(['name' => 'test', 'email' => $email]);
        }

        $source->reset();

        $action = new \rcmail_action_contacts_move();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'contacts', 'move');

        $_POST = [
            '_cid' => implode(',', $cids),
            '_to' => '0',
            '_togid' => $group_id,
            '_source' => \rcube_addressbook::TYPE_RECIPIENT,
        ];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        return $output->getOutput()['exec'];
    }

    /**
     * Get email addresses of existing contacts
     */
    private function emails($table)
    {
        $db = \rcmail::get_instance()->get_dbh();
        $query = $db->query("SELECT `email` FROM `{$table}`" . ($table == 'contacts' ? ' WHERE `del` = 0' : '') . ' ORDER BY `email`');
        $emails = [];

        while ($row = $db->fetch_assoc($query)) {
            $emails[] = $row['email'];
        }

        return $emails;
    }
}
