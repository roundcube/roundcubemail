<?php

namespace Roundcube\Tests\Browser\Mail;

use PHPUnit\Framework\Attributes\Group;
use Roundcube\Tests\Browser\Bootstrap;
use Roundcube\Tests\Browser\Browser;
use Roundcube\Tests\Browser\Components\Dialog;
use Roundcube\Tests\Browser\TestCase;

class PreviewTest extends TestCase
{
    #[\Override]
    public static function setUpBeforeClass(): void
    {
        Bootstrap::init_imap(true);
        Bootstrap::purge_mailbox('INBOX');

        // import email messages
        foreach (glob(TESTS_DIR . 'data/mail/list_??.eml') as $f) {
            Bootstrap::import_message($f, 'INBOX');
        }
    }

    /**
     * Test opening an email in preview frame
     */
    public function testPreview()
    {
        $this->browse(function ($browser) {
            $browser->go('mail');

            $browser->waitFor('#messagelist tbody tr:first-child')
                ->click('#messagelist tbody tr:first-child')
                ->waitForMessage('loading', 'Loading...')
                ->waitFor('#messagecontframe')
                ->waitUntilMissing('#messagestack');

            // On phone check frame controls
            if ($browser->isPhone()) {
                $browser->with('#layout-content .footer', static function ($browser) {
                    $browser->assertVisible('a.button.prev.disabled')
                        ->assertVisible('a.button.next:not(.disabled)')
                        ->assertVisible('a.button.reply:not(.disabled)')
                        ->assertSeeIn('a.button.prev', 'Previous')
                        ->assertSeeIn('a.button.reply', 'Reply')
                        ->assertSeeIn('a.button.next', 'Next');
                });
            }

            $browser->withinFrame('#messagecontframe', function ($browser) {
                $browser->waitFor('img.contactphoto');

                // Privacy warning
                $browser->assertVisible('#remote-objects-message.alert-warning')
                    ->assertSeeIn('#remote-objects-message', 'To protect your privacy remote resources have been blocked.');

                // Images
                $this->assertMatchesRegularExpression('/action=get/', $browser->attribute('p#v1attached > img', 'src'));
                $this->assertMatchesRegularExpression('/blocked/', $browser->attribute('p#v1remote > img', 'src'));

                // Attachments list
                $browser->assertMissing('#attachment-list');
            });

            // On phone check Back button
            if ($browser->isPhone()) {
                $browser->click('#layout-content .header a.back-list-button')
                    ->assertVisible('#messagelist');
            }

            $browser->click('#messagelist tbody tr:nth-child(2)')
                ->waitForMessage('loading', 'Loading...')
                ->waitFor('#messagecontframe')
                ->waitUntilMissing('#messagestack');

            // On phone check frame controls
            if ($browser->isPhone()) {
                $browser->with('#layout-content .footer', static function ($browser) {
                    $browser->assertVisible('a.button.prev:not(.disabled)')
                        ->assertVisible('a.button.next.disabled')
                        ->assertVisible('a.button.reply:not(.disabled)');
                });
            }

            $browser->withinFrame('#messagecontframe', static function ($browser) {
                $browser->waitFor('img.contactphoto')
                    ->assertMissing('#remote-objects-message');

                // Attachments list
                $browser->with('#attachment-list', static function ($browser) {
                    $browser->assertVisible('li:nth-child(1).text.plain')
                        ->assertSeeIn('li:nth-child(1) .attachment-name', 'lines.txt')
                        ->assertSeeIn('li:nth-child(1) .attachment-size', '(~13 B)')
                        ->assertVisible('li:nth-child(2).text.plain')
                        ->assertSeeIn('li:nth-child(2) .attachment-name', 'lines_lf.txt')
                        ->assertSeeIn('li:nth-child(2) .attachment-size', '(~11 B)')
                        ->click('li:nth-child(1) a.dropdown');
                });

                if (!$browser->isPhone()) {
                    $browser->waitFor('#attachmentmenu')
                        ->with('#attachmentmenu', static function ($browser) {
                            $browser->assertVisible('a.extwin:not(.disabled)')
                                ->assertVisible('a.download:not(.disabled)')
                                ->click('a.download');
                        });
                }
            });

            if ($browser->isPhone()) {
                $browser->waitFor('#attachmentmenu-clone')
                    ->with('#attachmentmenu-clone', static function ($browser) {
                        $browser->assertVisible('a.extwin:not(.disabled)')
                            ->assertVisible('a.download:not(.disabled)')
                            ->click('a.download');
                    });
            }

            $txt = $browser->readDownloadedFile('lines.txt');

            $this->assertTrue(strlen($txt) == 13);
            $this->assertSame("foo\r\nbar\r\ngna", $txt);
            $browser->removeDownloadedFile('lines.txt');

            // On phone check Back button
            if ($browser->isPhone()) {
                $browser->click('#layout-content .header a.back-list-button')
                    ->assertVisible('#messagelist');
            }
        });
    }

    /**
     * Test "X more..." link on mail preview with many recipients,
     * and some more
     *
     * @group failsonga-phone
     */
    #[Group('failsonga-phone')]
    public function testPreviewMorelink()
    {
        $this->browse(static function ($browser) {
            $browser->go('mail');

            $browser->waitFor('#messagelist tbody tr:last-child')
                ->click('#messagelist tbody tr:last-child')
                // ->waitForMessage('loading', 'Loading...')
                ->waitFor('#messagecontframe')
                ->waitUntilMissing('#messagestack');

            $browser->withinFrame('#messagecontframe', static function ($browser) {
                $browser->waitFor('img.contactphoto');

                $browser->assertSeeIn('.subject', 'Lines')
                    ->assertSeeIn('.message-part div.pre', 'Plain text message body.')
                    ->assertVisible('.message-part div.pre .sig');

                $browser->assertMissing('.header-headers')
                    ->click('a.headers-details')
                    ->waitFor('.header-headers')
                    ->assertVisible('.header.cc')
                    ->assertSeeIn('.header.cc', 'test10@domain.tld')
                    ->assertDontSeeIn('.header.cc', 'test11@domain.tld')
                    ->assertSeeIn('.header.cc a.morelink', '2 more...')
                    ->click('.header.cc a.morelink');
            });

            $browser->with(new Dialog(), static function ($browser) {
                $browser->assertDialogTitle('Cc')
                    ->assertDialogContent('test1@domain.tld')
                    ->assertDialogContent('test12@domain.tld')
                    ->assertElementsCount('@content span.adr', 12)
                    ->assertButton('cancel', 'Close')
                    ->clickButton('cancel');
            });
        });
    }

    /**
     * Test that on phone a message is displayed before its remote images are loaded (#10087)
     */
    public function testPreviewSlowImage()
    {
        if (!Browser::isPhone()) {
            $this->markTestSkipped('On bigger screens the preview frame is always visible');
        }

        // Accepts connections, but never sends a response
        $server = stream_socket_server('tcp://0.0.0.0:0');
        $port = substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        $url = 'http://' . parse_url(self::getServerUrl(), \PHP_URL_HOST) . ":{$port}/image.png";

        $message = "From: test-from@domain.tld\r\n"
            . "To: test-to@domain.tld\r\n"
            . "Subject: Slow image\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "\r\n"
            . "<html><body><p id=\"text\">Slow image: <img src=\"{$url}\"></p></body></html>\r\n";

        Bootstrap::get_storage()->save_message('INBOX', $message);

        $this->browse(function ($browser) use ($server) {
            $browser->go('mail');

            $browser->waitFor('#messagelist tbody tr:first-child')
                ->assertSeeIn('#messagelist tbody tr:first-child', 'Slow image')
                ->assertMissing('#messagecontframe');

            // Open the message with remote images allowed, store the frame state at the time it is displayed.
            // WebDriver commands wait for the frame to load, so we can't use them until the image is done.
            $browser->script(<<<'EOF'
                setTimeout(function () {
                    var frame = $('#messagecontframe'), timer = setInterval(function () {
                        if (frame.is(':visible')) {
                            clearInterval(timer);
                            window.preview_state = frame[0].contentWindow.document.readyState;
                        }
                    }, 10);

                    rcmail.show_message(rcmail.message_list.get_first_row(), true, true);
                }, 100);
                EOF);

            // The browser requests the image, make it fail after some time
            $image = stream_socket_accept($server, 10);
            $this->assertIsResource($image);
            sleep(3);
            fclose($image);
            fclose($server);

            $browser->waitUntil('window.preview_state')
                ->assertScript('window.preview_state', 'interactive')
                ->waitUntilMissing('#messagestack')
                ->assertVisible('#messagecontframe')
                ->assertMissing('#messagelist');
        });
    }
}
