<?php

namespace Roundcube\Tests\Actions\Settings;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputJsonMock;

/**
 * Test class to test rcmail_action_settings_folder_purge
 */
class FolderPurgeTest extends ActionTestCase
{
    /**
     * Test purging a folder
     */
    public function test_purge()
    {
        $action = new \rcmail_action_settings_folder_purge();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'settings', 'folder-purge');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('move_message', true)
            ->registerFunction('get_quota', false);

        $_POST = ['_mbox' => 'Test'];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('folder-purge', $result['action']);
        $this->assertSame(0, $result['env']['messagecount']);
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.display_message("Message(s) moved successfully.","confirmation",0);'));
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.show_folder("Test",null,true);'));
        $this->assertTrue(!str_contains(\Roundcube\Tests\getExec($result), 'this.set_quota'));
    }

    /**
     * Test purging a Trash folder
     */
    public function test_purge_trash()
    {
        $action = new \rcmail_action_settings_folder_purge();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'settings', 'folder-purge');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('delete_message', true)
            ->registerFunction('get_quota', false);

        $_POST = ['_mbox' => 'Trash'];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('folder-purge', $result['action']);
        $this->assertSame(0, $result['env']['messagecount']);
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.display_message("Folder successfully emptied.","confirmation",0);'));
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.show_folder("Trash",null,true);'));
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.set_quota'));
    }

    /**
     * Test handling errors
     */
    public function test_purge_errors()
    {
        $action = new \rcmail_action_settings_folder_purge();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'settings', 'folder-purge');

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('move_message', false)
            ->registerFunction('get_error_code', -1)
            ->registerFunction('get_response_code', \rcube_storage::READONLY);

        $_POST = ['_mbox' => 'Test'];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('folder-purge', $result['action']);
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.display_message("Unable to perform operation. Folder is read-only.","error",0);'));
    }
}
