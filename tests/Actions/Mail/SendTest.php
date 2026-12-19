<?php

namespace Roundcube\Tests\Actions\Mail;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputHtmlMock;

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
     * First "Send": the message is delivered once and the compose data is removed
     */
    public function test_send()
    {
        [$output, $deliveries] = $this->runSend([
            'compose_data_101' => ['id' => '101', 'param' => [], 'mailbox' => 'INBOX', 'mode' => null],
        ]);

        $result = $output->getOutput();

        $this->assertSame(1, $deliveries());
        $this->assertStringContainsString('Message sent successfully.', $result);
        $this->assertArrayNotHasKey('compose_data_101', $_SESSION);
        $this->assertSame('101', $_SESSION['last_compose_session']);
    }

    /**
     * "Send" clicked again after the message was sent and saved, e.g. because the response
     * of the first request was lost: report that it was sent, not an internal error
     */
    public function test_send_again_after_sent()
    {
        [$output, $deliveries] = $this->runSend([
            'last_compose_session' => '101',
        ]);

        $result = $output->getOutput();

        $this->assertSame(0, $deliveries());
        $this->assertStringContainsString('sent_successfully', $result);
        $this->assertStringContainsString('The message was already sent.', $result);
        $this->assertStringNotContainsString('An internal error occurred', $result);
    }

    /**
     * "Send" clicked again after the message was delivered, but saving it into Sent failed
     * (the response with the "not saved yet" notice was lost): do not deliver it twice
     */
    public function test_send_again_after_delivery_with_save_error()
    {
        [$output, $deliveries] = $this->runSend([
            'compose_data_101' => ['id' => '101', 'param' => [], 'mailbox' => 'INBOX', 'mode' => null, 'sent' => true],
        ]);

        $result = $output->getOutput();

        $this->assertSame(0, $deliveries());
        $this->assertStringContainsString('sent_successfully', $result);
        $this->assertStringContainsString('The message was already sent.', $result);
        // the compose data stays, so the message can still be saved (is_sent flow on the client)
        $this->assertArrayHasKey('compose_data_101', $_SESSION);
    }

    /**
     * "Send" clicked again while a previous request still delivers the same message
     * (slow SMTP server, client side timeout): do not deliver it twice
     */
    public function test_send_again_while_sending()
    {
        [$output, $deliveries] = $this->runSend([
            'compose_data_101' => ['id' => '101', 'param' => [], 'mailbox' => 'INBOX', 'mode' => null, 'sending' => time() - 30],
        ]);

        $result = $output->getOutput();

        $this->assertSame(0, $deliveries());
        $this->assertStringContainsString('The message is already being sent.', $result);
        $this->assertStringNotContainsString('sent_successfully', $result);
        // this request must not write its (stale) copy of the session over the one of the request that sends
        $this->assertTrue(\rcmail::get_instance()->session->nowrite);
    }

    /**
     * Run the send action for compose ID 101 with the given session, count SMTP deliveries
     */
    protected function runSend($session)
    {
        $rcmail = \rcmail::get_instance();
        $action = new \rcmail_action_mail_send();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', 'send');
        $rcmail->session->nowrite = false;

        self::initDB('identities');
        self::initUser();
        // no Sent folder, so a successful delivery is the end of the request (no IMAP needed)
        $rcmail->config->set('sent_mbox', '');

        $count = 0;
        $rcmail->plugins->register_hook('message_before_send', static function ($args) use (&$count) {
            $count++;
            $args['abort'] = true;
            $args['result'] = true;
            return $args;
        });

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SESSION = $session;
        $_GET = ['_unlock' => 'loading123'];
        $_POST = ['_id' => '101', '_from' => '1', '_to' => 'test@example.org', '_subject' => 'Test', '_message' => 'Test'];

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        return [$output, static function () use (&$count) { return $count; }];
    }
}
