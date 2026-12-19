<?php

namespace Roundcube\Tests\Browser\Mail;

use Roundcube\Tests\Browser\Bootstrap;
use Roundcube\Tests\Browser\TestCase;

class RefreshTest extends TestCase
{
    #[\Override]
    public static function setUpBeforeClass(): void
    {
        Bootstrap::init_imap(true);
        Bootstrap::purge_mailbox('INBOX');

        for ($i = 0; $i < 40; $i++) {
            Bootstrap::import_message(TESTS_DIR . 'data/mail/list_00.eml', 'INBOX');
        }
    }

    /**
     * Test that refreshing the list keeps it scrolled where it was (#6551)
     */
    public function testRefreshKeepsScroll()
    {
        $this->browse(function ($browser) {
            if (!$browser->isDesktop()) {
                $this->markTestSkipped('The list and the preview are on separate screens');
            }

            $browser->go('mail');
            $browser->waitUntilNotBusy();

            // scroll down and select a message there
            $browser->script('rcmail.message_list.frame.scrollTop = 300');
            [$uid, $id] = $browser->driver->executeScript(
                'var f = rcmail.message_list.frame, rows = rcmail.message_list.tbody.rows, i;'
                . 'for (i = 0; i < rows.length; i++) if (rows[i].offsetTop > f.scrollTop + 100) return [rows[i].uid, rows[i].id];'
            );
            $browser->click("#{$id} td.subject")->waitUntilNotBusy();

            $top = static function () use ($browser, $uid) {
                return $browser->driver->executeScript(
                    "return rcmail.message_list.rows['{$uid}'].obj.offsetTop - rcmail.message_list.frame.scrollTop"
                );
            };
            $before = $top();

            // new mail arrives, refresh the list
            Bootstrap::import_message(TESTS_DIR . 'data/mail/list_00.eml', 'INBOX');
            $browser->click('#layout-list .header a.refresh')->waitUntilNotBusy();
            $browser->waitFor('#messagelist tbody tr:nth-child(41)');

            // the selected message stays where it was on the screen
            $this->assertSame($before, $top());
            $browser->assertHasClass("#{$id}", 'selected');

            // clicking the selected message doesn't scroll the list to the top
            $browser->click("#{$id} td.subject")->waitUntilNotBusy();
            $this->assertSame($before, $top());
        });
    }
}
