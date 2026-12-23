<?php

namespace Roundcube\Tests\Browser\Mail;

use Facebook\WebDriver\WebDriverKeys;
use PHPUnit\Framework\Attributes\Depends;
use Roundcube\Tests\Browser\Bootstrap;
use Roundcube\Tests\Browser\Components\App;
use Roundcube\Tests\Browser\Components\HtmlEditor;
use Roundcube\Tests\Browser\Components\RecipientInput;
use Roundcube\Tests\Browser\TestCase;

class ComposeTest extends TestCase
{
    #[\Override]
    public static function setUpBeforeClass(): void
    {
        Bootstrap::init_db();
    }

    public function testCompose()
    {
        $this->browse(static function ($browser) {
            $browser->go('mail');

            $browser->clickTaskMenuItem('compose');

            // check task and action
            $browser->with(new App(), static function ($browser) {
                $browser->assertEnv('task', 'mail');
                $browser->assertEnv('action', 'compose');

                // these objects should be there always
                $browser->assertObjects([
                    'qsearchbox',
                    'addressbookslist',
                    'contactslist',
                    'messageform',
                    'attachmentlist',
                    'filedrop',
                    'uploadform',
                ]);
            });

            // Toolbar menu
            $browser->assertToolbarMenu(
                ['save.draft', 'responses', 'spellcheck'], // active items
                ['signature'], // inactive items
            );

            if ($browser->isPhone()) {
                $browser->assertToolbarMenu(['options'], []);
            } else {
                $browser->assertToolbarMenu(['attach'], []);
                $browser->assertMissing('#toolbar-menu a.options');
            }

            // Task menu
            $browser->assertTaskMenu('compose');

            // Header inputs
            $browser->assertVisible('#_from');
            $browser->assertVisible('#compose-subject');
            $browser->assertInputValue('#compose-subject', '');

            // Mail body input
            $browser->assertVisible('#composebodycontainer.html-editor');
            $browser->assertVisible('#composebodycontainer > textarea');

            if ($browser->isPhone()) {
                $browser->clickToolbarMenuItem('options');
            }

            // Compose options
            $browser->assertSeeIn('#layout-sidebar .header', 'Options and attachments');
            $browser->assertVisible('#compose-attachments');

            if ($browser->isPhone()) {
                $browser->click('#layout-sidebar a.back-content-button');
            }
        });
    }

    /**
     * @depends testCompose
     */
    #[Depends('testCompose')]
    public function testPlainEditor()
    {
        // Test for #7230: Shift+PageUp text selection
        // and copy-pasting with keyboard
        $this->browse(static function ($browser) {
            $browser->with(new HtmlEditor('composebodycontainer'), static function ($browser) {
                $browser->assertMode(HtmlEditor::MODE_PLAIN)
                    ->type('@plain-body', "line1\nline2\n")
                    ->keys('@plain-body', [WebDriverKeys::SHIFT, WebDriverKeys::PAGE_UP])
                    ->keys('@plain-body', [WebDriverKeys::CONTROL, 'c'])
                    ->keys('@plain-body', [WebDriverKeys::CONTROL, 'x'])
                    ->keys('@plain-body', [WebDriverKeys::CONTROL, 'v'])
                    ->keys('@plain-body', [WebDriverKeys::CONTROL, 'v'])
                    ->assertValue('@plain-body', "line1\nline2\nline1\nline2\n");
            });
        });

        // Test switching to HTML and back
        $this->browse(static function ($browser) {
            $browser->with(new HtmlEditor('composebodycontainer'), static function ($browser) {
                $browser->switchMode(HtmlEditor::MODE_HTML, true)
                    ->switchMode(HtmlEditor::MODE_PLAIN)
                    ->assertValue('@plain-body', "line1\nline2\nline1\nline2")
                    ->switchMode(HtmlEditor::MODE_HTML, false);
            });
        });
    }

    /**
     * @depends testCompose
     */
    #[Depends('testCompose')]
    public function testRecipientInput()
    {
        // Test for #7231: Recipient input bug when using click
        // to select a contact from autocomplete list
        $this->browse(static function ($browser) {
            $browser->with(new RecipientInput('#compose_to'), static function ($browser) {
                $browser->type('@input', 'johndoe@e')
                    ->withinBody(static function ($browser) {
                        $browser->whenAvailable('#rcmKSearchpane', static function ($browser) {
                            $browser->click('li:first-child');
                        });
                    })
                    ->waitFor('@recipient')
                    ->assertElementsCount('@recipient', 1)
                    ->assertRecipient(1, 'John Doe <johndoe@example.org>');
            });
        });
    }

    /**
     * @depends testRecipientInput
     */
    #[Depends('testRecipientInput')]
    public function testInsertContact()
    {
        // Test for #8724: Contact from a source with an ID starting with 'E'
        // must not be handled as a group
        $this->browse(static function ($browser) {
            $browser->script(<<<'JS'
                rcmail.env.contactdata = { 'Employees-1-0': 'Jane Doe <janedoe@example.org>' };
                rcmail.list_contacts_clear();
                rcmail.add_contact_row('Employees-1-0', { contact: 'Jane Doe' }, 'person');
                rcmail.contact_list.select('Employees-1-0');
                rcmail.compose_add_recipient('to');
                JS);

            $browser->with(new RecipientInput('#compose_to'), static function ($browser) {
                $browser->assertElementsCount('@recipient', 2)
                    ->assertRecipient(2, 'Jane Doe <janedoe@example.org>');
            });
        });
    }

    #[Depends('testCompose')]
    public function testRecipientDialogAtFractionalZoom()
    {
        $this->browse(static function ($browser) {
            $browser->script("document.documentElement.style.zoom = '90%';");

            try {
                $browser->click('#compose_to a.add.recipient');

                [$isVisible] = $browser->script(<<<'JS'
                    const source = document.querySelector('.ui-dialog #directorylist a');
                    const rect = source.getBoundingClientRect();
                    const hit = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);

                    return hit?.closest('#directorylist a') === source;
                    JS);

                self::assertTrue($isVisible, 'The first contact source should be visible inside the dialog.');
            } finally {
                $browser->script(<<<'JS'
                    rcmail.env.recipient_dialog?.dialog('close');
                    document.documentElement.style.removeProperty('zoom');
                    JS);
            }
        });
    }
}
