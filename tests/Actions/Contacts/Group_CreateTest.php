<?php

namespace Roundcube\Tests\Actions\Contacts;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputJsonMock;

/**
 * Test class to test rcmail_action_contacts_group_create
 */
class Group_CreateTest extends ActionTestCase
{
    /**
     * Test error handling
     */
    public function test_group_create_errors()
    {
        $action = new \rcmail_action_contacts_group_create();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'contacts', 'group-create');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        // Unset group name
        $_POST = ['_source' => '0', '_name' => ''];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('group-create', $result['action']);
        $this->assertSame('this.display_message("An error occurred while saving.","error",0);', trim(\Roundcube\Tests\getExec($result)));

        // Readonly addressbook
        $_POST = ['_source' => \rcube_addressbook::TYPE_RECIPIENT, '_name' => 'test'];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('group-create', $result['action']);
        $this->assertSame('this.display_message("This address source is read only.","warning",0);', trim(\Roundcube\Tests\getExec($result)));
    }

    /**
     * Test creating a group
     */
    public function test_group_create_success()
    {
        $action = new \rcmail_action_contacts_group_create();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'contacts', 'group-create');

        $this->assertTrue($action->checks());

        self::initDB('contacts');

        $_POST = ['_source' => '0', '_name' => 'test'];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('group-create', $result['action']);
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.display_message("Group created successfully.","confirmation",0);'));
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.insert_contact_group({"source":"0","id":"2","name":"test"});'));

        $db = \rcmail::get_instance()->get_dbh();
        $query = $db->query('SELECT * FROM `contactgroups` WHERE `user_id` = 1 AND `name` = \'test\'');
        $result = $db->fetch_assoc($query);

        $this->assertTrue(!empty($result));
    }
}
