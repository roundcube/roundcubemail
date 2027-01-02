<?php

namespace Roundcube\Tests\Actions\Mail;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\MessageMock;

use function Roundcube\Tests\getProperty;
use function Roundcube\Tests\invokeMethod;
use function Roundcube\Tests\setProperty;

/**
 * Test class to test rcmail_action_mail_compose
 */
class ComposeTest extends ActionTestCase
{
    /**
     * Class constructor
     */
    public function test_class()
    {
        $object = new \rcmail_action_mail_compose();

        $this->assertInstanceOf(\rcmail_action::class, $object);
    }

    /**
     * Test quote_text() method
     */
    public function test_quote_text()
    {
        $action = new \rcmail_action_mail_compose();

        $this->assertSame('> ', $action->quote_text(''));

        $result = $action->quote_text("test1\ntest2");
        $expected = "> test1\n> test2";

        $this->assertSame($expected, $result);

        $result = $action->quote_text("> test1\n> test2");
        $expected = ">> test1\n>> test2";

        $this->assertSame($expected, $result);
    }

    /**
     * Test compose_part_body() handling of text/enriched content
     */
    public function test_compose_part_body_enriched()
    {
        $message = new MessageMock(123);
        $set_part = static function ($body) use ($message) {
            $part = new \rcube_message_part();
            $part->mime_id = '1';
            [$part->ctype_primary, $part->ctype_secondary] = explode('/', $part->mimetype = 'text/enriched');
            $message->set_part_body(1, $body);
            return $part;
        };

        $action = new \rcmail_action_mail_compose();
        setProperty($action, 'MESSAGE', $message);
        setProperty($action, 'COMPOSE', ['mode' => \rcmail_sendmail::MODE_NONE]);

        $part = $set_part('<italic>the-text</italic>Test<script>alert(1)</script>');
        $result = $action->compose_part_body($part, true);
        $this->assertSame('<div id="nonebody1"><i>the-text</i>Test</div>', $result);

        $part = $set_part('<italic>the-text</italic>Test<script>alert(1)</script>');
        $result = $action->compose_part_body($part, false);
        $this->assertSame('_the-text_Test', $result);
    }

    /**
     * Test compose_part_body() handling of text/markdown content
     */
    public function test_compose_part_body_markdown()
    {
        $message = new MessageMock(123);
        $set_part = static function ($body) use ($message) {
            $part = new \rcube_message_part();
            $part->mime_id = '1';
            [$part->ctype_primary, $part->ctype_secondary] = explode('/', $part->mimetype = 'text/markdown');
            $message->set_part_body(1, $body);
            return $part;
        };

        $action = new \rcmail_action_mail_compose();
        setProperty($action, 'MESSAGE', $message);
        setProperty($action, 'COMPOSE', ['mode' => \rcmail_sendmail::MODE_NONE]);

        $part = $set_part('*test* it!<img src=x onerror=\'alert("vulnerable!")\'/>');
        $result = $action->compose_part_body($part, true);
        $this->assertSame('<p><em>test</em> it!</p>', trim($result));

        $part = $set_part('*test* it!<img src=x onerror=\'alert("vulnerable!")\'/>');
        $result = $action->compose_part_body($part, false);
        $this->assertSame('_test_ it!', $result);
    }

    /**
     * Test the reply body of an opaque S/MIME signed message (#10398)
     */
    public function test_prepare_message_body_smime_signed_data()
    {
        $file = TESTS_DIR . 'MessageRendering/data/greenmail/test-message-rendering@localhost/INBOX/smime-signed-data.eml';
        [, $body] = explode("\r\n\r\n", file_get_contents($file), 2);

        $part = new \rcube_message_part();
        $part->mime_id = '1';
        [$part->ctype_primary, $part->ctype_secondary] = explode('/', $part->mimetype = 'application/pkcs7-mime');
        $part->ctype_parameters = ['smime-type' => 'signed-data', 'name' => 'smime.p7m'];
        $part->encoding = 'base64';
        $part->size = strlen($body);
        $part->filename = 'smime.p7m';

        $action = new \rcmail_action_mail_compose();
        setProperty($action, 'MESSAGE', self::mockMessage($part, [base64_decode($body)]));
        setProperty($action, 'COMPOSE', ['mode' => \rcmail_sendmail::MODE_REPLY, 'id' => 'test']);

        $result = $action->prepare_message_body();

        $this->assertStringContainsString("\n> This message is signed, not encrypted. Grüße!", $result);
    }

    /**
     * Test $date, $d and $t variables of the reply intro (mailreplyintro) label
     */
    public function test_reply_header_date_time_variables()
    {
        $rcmail = \rcmail::get_instance();
        $config = [
            'timezone' => 'UTC',
            'date_long' => 'Y-m-d H:i',
            'date_format' => 'd.m.Y',
            'time_format' => 'g:i a',
            'prettydate' => true,
            'reply_mode' => 0,
        ];
        $saved_config = [];
        foreach ($config as $name => $value) {
            $saved_config[$name] = $rcmail->config->get($name);
            $rcmail->config->set($name, $value);
        }

        $rcmail->gettext('mailreplyintro'); // make sure the localization is loaded
        $saved_texts = getProperty($rcmail, 'texts');
        $set_label = static function ($text) use ($rcmail, $saved_texts) {
            setProperty($rcmail, 'texts', array_merge($saved_texts, ['mailreplyintro' => $text]));
        };

        $message = new MessageMock(123);
        $message->headers = new \rcube_message_header();
        $message->headers->from = 'Max $t <max@example.test>';
        $message->headers->date = 'Wed, 16 Dec 2026 14:05:00 +0000';

        $action = new \rcmail_action_mail_compose();
        setProperty($action, 'MESSAGE', $message);

        try {
            // $date keeps the date_long format
            $set_label('On $date, $sender wrote:');
            $this->assertSame('On 2026-12-16 14:05, Max $t wrote:', $action->get_reply_header($message));

            // $d uses date_format and $t uses time_format
            $set_label('Am $d um $t schrieb $sender:');
            $this->assertSame('Am 16.12.2026 um 2:05 pm schrieb Max $t:', $action->get_reply_header($message));

            $result = $action->create_reply_body('Text', false);
            $this->assertSame("Am 16.12.2026 um 2:05 pm schrieb Max \$t:\n> Text\n", $result);

            $result = $action->create_reply_body('<p>Text</p>', true);
            $this->assertStringStartsWith('<p id="reply-intro">Am 16.12.2026 um 2:05 pm schrieb Max $t:</p><blockquote><p>Text</p>', $result);

            // $d and $t are not relative ("Today") with prettydate, like $date
            $time = time() - 60;
            $message->headers->date = date('r', $time);
            $set_label('$d $t / $date');
            $expected = gmdate('d.m.Y', $time) . ' ' . gmdate('g:i a', $time) . ' / ' . gmdate('Y-m-d H:i', $time);
            $this->assertSame($expected, $action->get_reply_header($message));
        } finally {
            setProperty($rcmail, 'texts', $saved_texts);
            foreach ($saved_config as $name => $value) {
                $rcmail->config->set($name, $value);
            }
        }
    }

    /**
     * Invoke prepare_html_body() with a given compose mode and HTML body
     */
    private function invoke_prepare_html_body($mode, $body)
    {
        $object = new \rcmail_action_mail_compose();

        setProperty($object, 'COMPOSE', ['mode' => $mode], \rcmail_action_mail_compose::class);
        setProperty($object, 'MESSAGE', (object) ['is_safe' => true], \rcmail_action_mail_compose::class);
        setProperty($object, 'CID_MAP', [], \rcmail_action_mail_compose::class);

        return invokeMethod($object, 'prepare_html_body', [$body], \rcmail_action_mail_compose::class);
    }

    /**
     * Test that "Edit as New" (MODE_EDIT) does not wrap the body in a container
     * element. Wrapping accumulates extra <div> tags on every edit/send cycle (#9919).
     */
    public function test_prepare_html_body_edit_mode_has_no_container()
    {
        $result = $this->invoke_prepare_html_body(\rcmail_sendmail::MODE_EDIT, '<p>Hello world</p>');

        $this->assertStringNotContainsString('editbody', $result);
        $this->assertStringNotContainsString('<div', $result);
        $this->assertStringContainsString('Hello world', $result);
    }

    /**
     * Test that reply mode still wraps the (quoted) body in a container element,
     * so the #9919 fix does not regress style isolation for replies.
     */
    public function test_prepare_html_body_reply_mode_has_container()
    {
        $result = $this->invoke_prepare_html_body(\rcmail_sendmail::MODE_REPLY, '<p>Hello world</p>');

        $this->assertStringContainsString('replybody', $result);
        $this->assertStringContainsString('Hello world', $result);
    }

    /**
     * Test that "Edit as New" (MODE_EDIT) does not wrap the body in a <div> even
     * when the stored message's <body> tag carries a style attribute (as added by
     * send.php's default_font/default_font_size wrapping on every send). Without
     * this, the body callback still forwards the style attribute into a new <div>
     * on every edit/send cycle, so the accumulation from #9919 continues, just
     * without the "editbody" id (#9919).
     */
    public function test_prepare_html_body_edit_mode_strips_body_style()
    {
        $body = '<html><head></head><body style="font-size: 10pt; font-family: Verdana,Geneva,sans-serif;">'
            . "\r\n<p>Hello world</p></body></html>";

        $result = $this->invoke_prepare_html_body(\rcmail_sendmail::MODE_EDIT, $body);

        $this->assertStringNotContainsString('<div', $result);
        $this->assertStringContainsString('Hello world', $result);
    }

    /**
     * Test that reopening a saved draft (MODE_DRAFT) does not wrap the body in a
     * <div> either, mirroring MODE_EDIT - a draft can be saved and reopened
     * repeatedly just like Edit-as-New resends, so it is susceptible to the same
     * accumulation (#9919).
     */
    public function test_prepare_html_body_draft_mode_strips_body_style()
    {
        $body = '<html><head></head><body style="font-size: 10pt; font-family: Verdana,Geneva,sans-serif;">'
            . "\r\n<p>Hello world</p></body></html>";

        $result = $this->invoke_prepare_html_body(\rcmail_sendmail::MODE_DRAFT, $body);

        $this->assertStringNotContainsString('<div', $result);
        $this->assertStringContainsString('Hello world', $result);
    }

    /**
     * Test that forward mode still wraps the body in a container element,
     * so the #9919 fix does not regress style isolation for forwards.
     */
    public function test_prepare_html_body_forward_mode_has_container()
    {
        $result = $this->invoke_prepare_html_body(\rcmail_sendmail::MODE_FORWARD, '<p>Hello world</p>');

        $this->assertStringContainsString('forwardbody', $result);
        $this->assertStringContainsString('Hello world', $result);
    }
}
