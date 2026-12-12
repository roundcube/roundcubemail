<?php

namespace Roundcube\Tests\Actions\Contacts;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputJsonMock;

/**
 * Test class to test rcmail_action_contacts_copy
 */
class CopyTest extends ActionTestCase
{
    /**
     * Test copying pre-check errors
     */
    public function test_copy_pre_check_errors()
    {
        $action = new \rcmail_action_contacts_copy();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'contacts', 'copy');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        // Missing target addressbook
        $_POST = [
            '_cid' => 1,
            '_source' => '0',
        ];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('copy', $result['action']);
        $this->assertSame('this.display_message("Could not copy any contacts.","error",0);', trim(\Roundcube\Tests\getExec($result)));

        // target = source
        $_POST['_to'] = '0';

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('copy', $result['action']);
        $this->assertSame('this.display_message("Could not copy any contacts.","error",0);', trim(\Roundcube\Tests\getExec($result)));

        // target readonly
        $_POST['_to'] = \rcube_addressbook::TYPE_RECIPIENT;

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('copy', $result['action']);
        $this->assertSame('this.display_message("Could not copy any contacts.","error",0);', trim(\Roundcube\Tests\getExec($result)));

        // Non-existing contact
        $_POST = [
            '_cid' => 100,
            '_source' => \rcube_addressbook::TYPE_RECIPIENT,
            '_to' => '0',
        ];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('copy', $result['action']);
        $this->assertSame('this.display_message("Could not copy any contacts.","error",0);', trim(\Roundcube\Tests\getExec($result)));
    }

    /**
     * Test successful copying a contact
     */
    public function test_copy_success()
    {
        $action = new \rcmail_action_contacts_copy();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'contacts', 'copy');

        $this->assertTrue($action->checks());

        self::initDB('contacts');

        $rcmail = \rcmail::get_instance();
        $source = $rcmail->get_address_book(\rcube_addressbook::TYPE_RECIPIENT);
        $cid = $rcmail->contact_create(['email' => 'test@recipient.com'], $source);

        // Missing target addressbook
        $_POST = [
            '_cid' => $cid,
            '_source' => \rcube_addressbook::TYPE_RECIPIENT,
            '_to' => '0',
        ];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('copy', $result['action']);
        $this->assertSame('this.display_message("Successfully copied 1 contacts.","confirmation",0);', trim(\Roundcube\Tests\getExec($result)));

        // Check that the contact has been really added to the contacts db
        $db = $rcmail->get_dbh();
        $query = $db->query('SELECT count(*) AS cnt FROM `contacts` WHERE `user_id` = 1 AND `email` = ?', 'test@recipient.com');
        $result = $db->fetch_assoc($query);

        $this->assertSame('1', $result['cnt']);
    }

    /**
     * Test copying a contact with group assignment
     */
    public function test_copy_with_group()
    {
        $this->markTestIncomplete();
    }
}
