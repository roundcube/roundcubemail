<?php

namespace Roundcube\Tests\Actions\Mail;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputJsonMock;

/**
 * Test class to test rcmail_action_mail_nextunread
 */
class NextunreadTest extends ActionTestCase
{
    /**
     * Test finding the next unread message in the current folder
     */
    public function test_next_in_folder()
    {
        $storage = $this->mockStorage();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'nextunread');

        $_GET = ['_mbox' => 'INBOX', '_uid' => '5'];

        // Messages in the list order (newest first), unread: 3 and 7
        $storage->registerFunction('search_once', new \rcube_result_index('INBOX', '* SEARCH 3 7'))
            ->registerFunction('index_direct', new \rcube_result_index('INBOX', '* SORT 8 7 6 5 4 3 2 1'));

        $this->runAndAssert(new \rcmail_action_mail_nextunread(), OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertSame('nextunread', $result['action']);
        $this->assertStringContainsString('nextunread_goto("INBOX","3")', $result['exec']);
    }

    /**
     * Test the wrap-around at the end of the message list
     */
    public function test_wrap_around()
    {
        $storage = $this->mockStorage();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'nextunread');

        $_GET = ['_mbox' => 'INBOX', '_uid' => '1'];

        $storage->registerFunction('search_once', new \rcube_result_index('INBOX', '* SEARCH 3 7'))
            ->registerFunction('index_direct', new \rcube_result_index('INBOX', '* SORT 8 7 6 5 4 3 2 1'));

        $this->runAndAssert(new \rcmail_action_mail_nextunread(), OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertStringContainsString('nextunread_goto("INBOX","7")', $result['exec']);
    }

    /**
     * Test the fallback to the next folder when the current message is the only unread one
     */
    public function test_other_folder()
    {
        $storage = $this->mockStorage();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'nextunread');

        $_GET = ['_mbox' => 'INBOX', '_uid' => '5'];

        $storage
            // the current message is the only unread one in INBOX
            ->registerFunction('search_once', new \rcube_result_index('INBOX', '* SEARCH 5'))
            ->registerFunction('index_direct', new \rcube_result_index('INBOX', '* SORT 6 5 4'))
            // folders tree: the current folder is followed by "Work", "Trash" is skipped
            ->registerFunction('list_folders_subscribed', ['INBOX', 'Work', 'Trash'])
            ->registerFunction('count', 2)
            ->registerFunction('search_once', new \rcube_result_index('Work', '* SEARCH 2 4'))
            ->registerFunction('index_direct', new \rcube_result_index('Work', '* SORT 4 3 2 1'));

        $this->runAndAssert(new \rcmail_action_mail_nextunread(), OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertStringContainsString('nextunread_goto("Work","4")', $result['exec']);
    }

    /**
     * Test that nothing is done when there is no unread message left
     */
    public function test_no_unread_messages()
    {
        $storage = $this->mockStorage();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'nextunread');

        $_GET = ['_mbox' => 'INBOX', '_uid' => '1'];

        $storage
            ->registerFunction('search_once', new \rcube_result_index('INBOX', '* SEARCH'))
            ->registerFunction('index_direct', new \rcube_result_index('INBOX', '* SORT 3 2 1'))
            ->registerFunction('list_folders_subscribed', ['INBOX', 'Work'])
            ->registerFunction('count', 0);

        $this->runAndAssert(new \rcmail_action_mail_nextunread(), OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertSame('', $result['exec']);
    }

    /**
     * Test the class only
     */
    public function test_class()
    {
        $object = new \rcmail_action_mail_nextunread();

        $this->assertInstanceOf(\rcmail_action::class, $object);
    }
}
