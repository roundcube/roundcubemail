<?php

namespace Roundcube\Tests\Actions\Mail;

use Roundcube\Tests\ActionTestCase;

/**
 * Test class to test rcmail_action_mail_send
 */
class SendTest extends ActionTestCase
{
    /**
     * Class constructor
     */
    public function test_class()
    {
        $object = new \rcmail_action_mail_send();

        $this->assertInstanceOf(\rcmail_action::class, $object);
    }

    /**
     * Test that the attachment_get hook can exclude an attachment
     */
    public function test_add_attachments_abort()
    {
        $rcmail = \rcmail::get_instance();
        $rcmail->plugins->register_hook('attachment_get', static function ($args) {
            $args['abort'] = $args['name'] == 'skip.txt';
            return $args;
        });

        $message = new \Mail_mime();
        $attachments = [
            ['id' => '1', 'name' => 'skip.txt', 'mimetype' => 'text/plain', 'data' => 'skip', 'path' => ''],
            ['id' => '2', 'name' => 'keep.txt', 'mimetype' => 'text/plain', 'data' => 'keep', 'path' => ''],
        ];

        \rcmail_action_mail_send::add_attachments(null, $message, $attachments, false);

        $result = $message->getMessage();

        $this->assertStringContainsString('keep.txt', $result);
        $this->assertStringNotContainsString('skip.txt', $result);
    }
}
