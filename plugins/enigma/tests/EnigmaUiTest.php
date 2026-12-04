<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\TestCase;
use Roundcube\Tests\ExitException;
use Roundcube\Tests\OutputHtmlMock;

class EnigmaUiTest extends TestCase
{
    private $output;

    #[\Override]
    protected function setUp(): void
    {
        $rcmail = \rcmail::get_instance();
        $this->output = $rcmail->output;
        $_POST = [];
    }

    #[\Override]
    protected function tearDown(): void
    {
        \rcmail::get_instance()->output = $this->output;
        $_POST = [];
    }

    /**
     * Test message_ready() when a key from enigma_recipient_aliases is not found
     */
    public function test_message_ready_alias_key_not_found()
    {
        $html = $this->runMessageReady(new \enigma_error(\enigma_error::KEYNOTFOUND, '', [
            'missing' => 'user@example.com',
            'keyid' => 'BA76C22811A7BCA51A53DE4AA449D0407C441532',
        ]));

        $this->assertStringContainsString('enigma_key_not_found', $html);
        // The key server search uses the key ID
        $this->assertStringContainsString('"email":"0xBA76C22811A7BCA51A53DE4AA449D0407C441532"', $html);
        $this->assertStringContainsString(
            'Encryption failed. Public key not found for user@example.com. Key ID: BA76C22811A7BCA51A53DE4AA449D0407C441532.',
            $html
        );
    }

    /**
     * Test message_ready() when a recipient key is not found
     */
    public function test_message_ready_key_not_found()
    {
        $html = $this->runMessageReady(new \enigma_error(\enigma_error::KEYNOTFOUND, '', [
            'missing' => 'user@example.com',
        ]));

        $this->assertStringContainsString('enigma_key_not_found', $html);
        $this->assertStringContainsString('"email":"user@example.com"', $html);
        $this->assertStringContainsString('Encryption failed. Public key not found for user@example.com.', $html);
        $this->assertStringNotContainsString('Key ID', $html);
    }

    /**
     * Test message_ready() with HTML in a recipient address (the dialog text is HTML)
     */
    public function test_message_ready_key_not_found_escaping()
    {
        $html = $this->runMessageReady(new \enigma_error(\enigma_error::KEYNOTFOUND, '', [
            'missing' => '"<b onmouseover=alert(1)>"@example.com',
        ]));

        $this->assertStringContainsString('&quot;&lt;b onmouseover=alert(1)&gt;&quot;@example.com', $html);
        $this->assertStringNotContainsString('<b ', $html);
    }

    /**
     * Call message_ready() for an encrypted message, with an encryption error
     *
     * @return string HTML output
     */
    private function runMessageReady(\enigma_error $error)
    {
        $rcmail = \rcmail::get_instance();
        $rcmail->output = $output = new OutputHtmlMock('mail', true);

        $plugin = new \enigma($rcmail->plugins);
        $plugin->rc = $rcmail;
        $plugin->load_env();

        $plugin->engine = new class($error) extends \enigma_engine {
            private $error;

            public function __construct($error)
            {
                parent::__construct();
                $this->error = $error;
            }

            #[\Override]
            public function encrypt_message(&$message, $mode = null, $is_draft = false)
            {
                return $this->error;
            }
        };

        $_POST = ['_enigma_encrypt' => '1'];

        $ui = new \enigma_ui($plugin);

        try {
            $ui->message_ready(['message' => new \Mail_mime()]);
            $this->fail('Expected an exit after the error output');
        } catch (ExitException $e) {
            $this->assertSame(OutputHtmlMock::E_EXIT, $e->getCode());
        }

        return (string) $output->getOutput();
    }
}
