<?php

namespace Roundcube\Tests\Actions\Mail;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputJsonMock;

use function Roundcube\Tests\getProperty;

/**
 * Test class to test rcmail_action_mail_import
 */
class ImportTest extends ActionTestCase
{
    /**
     * Class constructor
     */
    public function test_class()
    {
        $action = new \rcmail_action_mail_import();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'import');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        $_SERVER['REQUEST_METHOD'] = 'POST';

        // No files uploaded case
        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertContains('Content-Type: application/json; charset=UTF-8', $output->headers);
        $this->assertSame('import', $result['action']);
        // TODO: Assert error message
        // $this->assertTrue(strpos($result['exec'], '') !== false);

        // Upload a EML file
        $_POST = [
            '_mbox' => 'Test',
        ];
        $_FILES['_file'] = [
            'name' => ['import.eml'],
            'type' => ['message/rfc822'],
            'tmp_name' => [__DIR__ . '/../../src/filename.eml'],
            'error' => [null],
            'size' => [123],
            'id' => [123],
        ];

        // Set expected storage function calls/results
        $storage = self::mockStorage()
            ->registerFunction('get_folder', 'Test')
            ->registerFunction('save_message', 123);

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertTrue(str_contains($result['exec'], 'Successfully imported 1 messages'));
        $this->assertTrue(str_contains($result['exec'], 'this.command("list")'));

        $args = $storage->methodCalls[1]['args'];
        $this->assertSame('Test', $args[0]);
        $this->assertTrue(str_starts_with($args[1], 'From: "Thomas B." <thomas@roundcube.net>'));
        // The message date (from the Date header) is used as INTERNALDATE
        $this->assertInstanceOf(\DateTime::class, $args[5]);
        $this->assertSame('2014-05-23 19:44:50 +0200', $args[5]->format('Y-m-d H:i:s O'));

        // Upload a MBOX file
        $_FILES['_file'] = [
            'name' => ['import.eml'],
            'type' => ['text/plain'],
            'tmp_name' => [__DIR__ . '/../../src/import.mbox'],
            'error' => [null],
            'size' => [123],
            'id' => [123],
        ];

        // Set expected storage function calls/results
        $storage = self::mockStorage()
            ->registerFunction('get_folder', 'Test')
            ->registerFunction('save_message', 1)
            ->registerFunction('save_message', 2)
            ->registerFunction('save_message', 3);

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertTrue(str_contains($result['exec'], 'Successfully imported 3 messages'));
        $this->assertTrue(str_contains($result['exec'], 'this.command("list")'));

        $args = $storage->methodCalls[1]['args'];
        $this->assertSame('Test', $args[0]);
        $this->assertTrue(str_starts_with($args[1], 'From: test@rc.net'));
        $this->assertStringContainsString('1234', $args[1]);
        // The date from the mbox from-line is used as INTERNALDATE
        $this->assertInstanceOf(\DateTime::class, $args[5]);
        $this->assertSame('2023-07-16 15:06:25 +0000', $args[5]->format('Y-m-d H:i:s O'));

        $args = $storage->methodCalls[2]['args'];
        $this->assertSame('Test', $args[0]);
        $this->assertTrue(str_starts_with($args[1], 'From: test1@rc.net'));
        $this->assertTrue(str_contains($args[1], "\nFrom me"));

        $args = $storage->methodCalls[3]['args'];
        $this->assertSame('Test', $args[0]);
        $this->assertTrue(str_starts_with($args[1], 'From: test2@rc.net'));
        $this->assertStringContainsString('XXXX', $args[1]);

        // TODO: Test error handling
        // TODO: Test ZIP file input
        $this->markTestIncomplete();
    }

    /**
     * Test import into a folder other than the open one
     */
    public function test_target_folder()
    {
        $_GET = ['_target_mbox' => 'A &- <b>'];
        $storage = self::mockStorage()
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('save_message', 123)
            ->registerFunction('count', 5);

        $result = $this->import(['import.eml' => 'filename.eml']);

        $this->assertSame('A &- <b>', $storage->methodCalls[1]['args'][0]);
        $this->assertSame(['A &- <b>', 'UNSEEN', true], $storage->methodCalls[2]['args']);
        $this->assertSame(
            [
                ['display_message', 'Successfully imported 1 messages into "A &amp; &lt;b&gt;"', 'confirmation', 0],
                ['set_unread_count', 'A &- <b>', 5, false, ''],
            ],
            $result
        );

        // The open folder specified as the target
        $_GET = ['_target_mbox' => 'INBOX'];
        self::mockStorage()
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('save_message', 123);

        $result = $this->import(['import.eml' => 'filename.eml']);

        $this->assertSame(
            [
                ['display_message', 'Successfully imported 1 messages into "Inbox"', 'confirmation', 0],
                ['command', 'list'],
            ],
            $result
        );
    }

    /**
     * Test import of files of which some are not messages
     */
    public function test_skipped_files()
    {
        self::mockStorage()
            ->registerFunction('get_folder', 'Test')
            ->registerFunction('save_message', 123)
            ->registerFunction('get_error_code', 0)
            ->registerFunction('get_response_code', \rcube_storage::UNKNOWN);

        // The type sent by the browser is not trusted, file names have to be escaped
        $result = $this->import(['<img src=x>.eml' => 'logo.jpg', 'import.eml' => 'filename.eml']);

        $this->assertSame('Successfully imported 1 messages into "Test"', $result[0][1]);
        $this->assertSame(
            ['display_message', 'Files that could not be imported (1): &lt;img src=x&gt;.eml', 'warning', 0],
            $result[1]
        );
        $this->assertSame(['command', 'list'], $result[2]);
        $this->assertCount(3, $result);

        // Many files with a long name, and the server refused one of them
        self::mockStorage()
            ->registerFunction('get_folder', 'Test')
            ->registerFunction('save_message', 123)
            ->registerFunction('save_message', false)
            ->registerFunction('get_error_code', \rcube_imap_generic::ERROR_NO)
            ->registerFunction('get_response_code', \rcube_storage::OVERQUOTA);

        $long = str_repeat('a', 50) . '.jpg';
        $result = $this->import([
            'import.eml' => 'filename.eml',
            $long => 'logo.jpg',
            '2.eml' => 'filename.eml',
            '3.jpg' => 'logo.jpg',
            '4.jpg' => 'logo.jpg',
        ]);

        $this->assertSame(
            'Files that could not be imported (4): ' . abbreviate_string($long, 40) . ', 2.eml, 3.jpg, ...',
            $result[1][1]
        );
        $this->assertStringContainsString('No free disk space', $result[2][1]);
        $this->assertSame('error', $result[2][2]);
        $this->assertSame(['command', 'list'], $result[3]);
    }

    /**
     * Test import errors
     */
    public function test_import_errors()
    {
        // Not a message
        $storage = self::mockStorage()
            ->registerFunction('get_folder', 'Test')
            ->registerFunction('get_error_code', 0)
            ->registerFunction('get_response_code', \rcube_storage::UNKNOWN);

        $result = $this->import(['logo.jpg' => 'logo.jpg', 'notes.txt' => 'htmlcom.txt']);

        $this->assertNotContains('save_message', array_column($storage->methodCalls, 'name'));
        $this->assertCount(1, $result);
        $this->assertStringStartsWith('Import failed!', $result[0][1]);
        $this->assertSame('error', $result[0][2]);

        // No permission to add messages to the folder
        $_GET = ['_target_mbox' => 'ReadOnly'];
        self::mockStorage()
            ->registerFunction('get_folder', 'Test')
            ->registerFunction('save_message', false)
            ->registerFunction('get_error_code', \rcube_imap_generic::ERROR_NO)
            ->registerFunction('get_response_code', \rcube_storage::NOPERM);

        $result = $this->import(['import.eml' => 'filename.eml']);

        $this->assertSame(
            [['display_message', 'Unable to perform operation. Permission denied.', 'error', 0]],
            $result
        );
    }

    /**
     * Run the action
     *
     * @param array $files Test file names indexed by the name used in the upload
     *
     * @return array Commands sent to the client
     */
    private function import($files)
    {
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'import');

        $_FILES['_file'] = [
            'name' => array_map('strval', array_keys($files)),
            'type' => array_fill(0, count($files), 'message/rfc822'),
            'tmp_name' => array_map(static fn ($file) => TESTS_DIR . 'src/' . $file, array_values($files)),
            'error' => array_fill(0, count($files), \UPLOAD_ERR_OK),
            'size' => array_fill(0, count($files), 123),
        ];

        $this->runAndAssert(new \rcmail_action_mail_import(), OutputJsonMock::E_EXIT);

        return getProperty($output, 'commands');
    }

    /**
     * Test save_message() setting the message date (INTERNALDATE)
     */
    public function test_save_message_date()
    {
        $storage = self::mockStorage()
            ->registerFunction('save_message', 1)
            ->registerFunction('save_message', 2)
            ->registerFunction('save_message', 3)
            ->registerFunction('save_message', 4)
            ->registerFunction('save_message', 5);

        // EML: use the Date header
        $message = "From: a@example.com\r\nDate: Thu, 1 Jan 2015 10:20:30 +0900\r\n\r\nBody";
        \rcmail_action_mail_import::save_message('Test', $message, 'eml');

        // EML without a body (headers only)
        $message = "From: a@example.com\r\nDate: Thu, 1 Jan 2015 10:20:30 +0900";
        \rcmail_action_mail_import::save_message('Test', $message, 'eml');

        // EML without a Date header: a date-like line in the body must be ignored
        $message = "From: a@example.com\r\nSubject: Test\r\n\r\nDate: Thu, 1 Jan 2015 10:20:30 +0900";
        \rcmail_action_mail_import::save_message('Test', $message, 'eml');

        // EML with an unparsable Date header
        $message = "From: a@example.com\r\nDate: not a date\r\n\r\nBody";
        \rcmail_action_mail_import::save_message('Test', $message, 'eml');

        // Mbox from-line without a recognized date: fall back to the Date header
        $message = "From sender@example.com\nFrom: a@example.com\nDate: Thu, 1 Jan 2015 10:20:30 +0900\n\nBody";
        \rcmail_action_mail_import::save_message('Test', $message, 'mbox');

        $dates = array_map(static function ($call) {
            return $call['args'][5] ? $call['args'][5]->format('Y-m-d H:i:s O') : null;
        }, $storage->methodCalls);

        $this->assertSame(
            [
                '2015-01-01 10:20:30 +0900',
                '2015-01-01 10:20:30 +0900',
                null,
                null,
                '2015-01-01 10:20:30 +0900',
            ],
            $dates
        );
    }
}
