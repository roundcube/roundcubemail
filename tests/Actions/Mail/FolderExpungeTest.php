<?php

namespace Roundcube\Tests\Actions\Mail;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputJsonMock;

/**
 * Test class to test rcmail_action_mail_folder_expunge
 */
class FolderExpungeTest extends ActionTestCase
{
    /**
     * Class constructor
     */
    public function test_class()
    {
        $object = new \rcmail_action_mail_folder_expunge();

        $this->assertInstanceOf(\rcmail_action::class, $object);
    }

    /**
     * Test expunging a folder
     */
    public function test_folder_expunge()
    {
        $action = new \rcmail_action_mail_folder_expunge();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'expunge');

        $this->assertTrue($action->checks());

        $_POST = ['_mbox' => 'INBOX'];

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('expunge_folder', true)
            ->registerFunction('get_quota', false);

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('expunge', $result['action']);
        $this->assertTrue(str_contains(\Roundcube\Tests\getExec($result), 'this.display_message("Folder successfully compacted.","confirmation",0);'));
        $this->assertTrue(!str_contains(\Roundcube\Tests\getExec($result), 'this.set_quota('));
    }

    /**
     * Test expunging a folder (with reload)
     */
    public function test_folder_expunge_with_reload()
    {
        $action = new \rcmail_action_mail_folder_expunge();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'expunge');

        $this->assertTrue($action->checks());

        $_POST = ['_mbox' => 'INBOX'];
        $_REQUEST = ['_reload' => 1];

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('expunge_folder', true)
            ->registerFunction('get_quota', false);

        $action->run();

        $commands = $output->getProperty('commands');

        $this->assertNull($output->getOutput());
        $this->assertSame('list', \rcmail::get_instance()->action);
        $this->assertCount(3, $commands);
        $this->assertSame([
                'display_message',
                'Folder successfully compacted.',
                'confirmation',
                0,
            ],
            $commands[0]
        );
        $this->assertSame('set_quota', $commands[1][0]);
        $this->assertSame('message_list.clear', $commands[2][0]);
    }

    /**
     * Test expunging error
     */
    public function test_folder_expunge_error()
    {
        $action = new \rcmail_action_mail_folder_expunge();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'expunge');

        $_POST = ['_mbox' => 'INBOX'];

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('expunge_folder', false)
            ->registerFunction('get_error_code', -1)
            ->registerFunction('get_response_code', \rcube_storage::READONLY);

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('expunge', $result['action']);
        $this->assertSame('this.display_message("Unable to perform operation. Folder is read-only.","error",0);', trim(\Roundcube\Tests\getExec($result)));
    }

    /**
     * Test security check (folder is required)
     */
    public function test_run_empty_post()
    {
        $action = new \rcmail_action_mail_folder_expunge();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'expunge');

        $this->assertTrue($action->checks());

        $_POST = [];

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('expunge', $result['action']);
        $this->assertStringContainsString('this.display_message("An internal error occurred', \Roundcube\Tests\getExec($result));
    }
}
