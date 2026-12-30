<?php

namespace Roundcube\Tests\Actions\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputHtmlMock;
use Roundcube\Tests\OutputJsonMock;

use function Roundcube\Tests\setProperty;

/**
 * Test class to test rcmail_action_mail_index
 */
class IndexTest extends ActionTestCase
{
    /**
     * Test run() method in HTTP mode
     */
    public function test_run_http()
    {
        $action = new \rcmail_action_mail_index();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        $_GET = ['_uid' => 10];

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('set_options')
            ->registerFunction('get_pagesize', 10)
            ->registerFunction('set_charset')
            ->registerFunction('is_connected', true)
            ->registerFunction('set_folder')
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('get_threading', false)
            ->registerFunction('get_pagesize', 10)
            ->registerFunction('get_capability', false)
            ->registerFunction('get_capability', false)
            ->registerFunction('set_folder')
            ->registerFunction('set_page')
            ->registerFunction('set_threading');

        $action->run();

        $this->assertSame([], $output->headers);
        $this->assertNull($output->getOutput());
        $this->assertSame('Inbox', $output->getProperty('pagetitle'));
        $this->assertSame('INBOX', $output->get_env('mailbox'));
        $this->assertSame(10, $output->get_env('pagesize'));
        $this->assertSame('/', $output->get_env('delimiter'));
        $this->assertSame('widescreen', $output->get_env('layout'));
        $this->assertSame('Drafts', $output->get_env('drafts_mailbox'));
        $this->assertSame('Trash', $output->get_env('trash_mailbox'));
        $this->assertSame('Junk', $output->get_env('junk_mailbox'));
        $this->assertSame(10, $output->get_env('list_uid'));
    }

    /**
     * Test run() method in AJAX mode
     */
    public function test_run_ajax()
    {
        $action = new \rcmail_action_mail_index();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'list');

        $this->assertTrue($action->checks());

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('set_options')
            ->registerFunction('get_pagesize', 10)
            ->registerFunction('set_charset')
            ->registerFunction('is_connected', true)
            ->registerFunction('set_folder')
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('get_threading', false)
            ->registerFunction('get_pagesize')
            ->registerFunction('get_capability', false)
            ->registerFunction('get_capability', false)
            ->registerFunction('set_folder')
            ->registerFunction('set_page')
            ->registerFunction('set_threading');

        $action->run();

        $this->assertSame([], $output->headers);
        $this->assertNull($output->getOutput());
        $this->assertSame('', $output->getProperty('pagetitle'));
        $this->assertSame('INBOX', $output->get_env('mailbox'));
        $this->assertSame(10, $output->get_env('pagesize'));
        $this->assertSame(1, $output->get_env('current_page'));
        $this->assertSame('/', $output->get_env('delimiter'));
        $this->assertSame('widescreen', $output->get_env('layout'));
        $this->assertSame('Drafts', $output->get_env('drafts_mailbox'));
        $this->assertSame('Trash', $output->get_env('trash_mailbox'));
        $this->assertSame('Junk', $output->get_env('junk_mailbox'));
    }

    /**
     * Test that a request bound to a search context that does not exist
     * in the session anymore is aborted (#9671).
     *
     * Without this guard e.g. a "select all" (_uid=*) delete request would
     * resolve '*' to the whole folder and delete all its messages instead of
     * only the (no longer existing) search result.
     */
    public function test_run_aborts_request_on_lost_search_context()
    {
        foreach (['delete', 'move', 'refresh', 'check-recent'] as $act) {
            $action = new \rcmail_action_mail_index();
            $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', $act);

            $_POST = ['_uid' => '*', '_mbox' => 'INBOX', '_search' => '1234567890'];
            $_REQUEST = $_POST;

            // The search context is not in the session (e.g. it has been
            // overwritten by a search in another browser tab)
            unset($_SESSION['search'], $_SESSION['search_request']);

            self::mockStorage()
                ->registerFunction('set_folder')
                ->registerFunction('set_page')
                ->registerFunction('set_threading');

            $this->runAndAssert($action, OutputJsonMock::E_EXIT);

            $result = $output->getOutput();

            $this->assertIsArray($result, "Action '{$act}' was not aborted");
            $this->assertStringContainsString('display_message', $result['exec']);
            $this->assertStringContainsString('"error"', $result['exec']);
        }

        // Same with a search context in the session that does not match the request
        $action = new \rcmail_action_mail_index();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'delete');

        $_POST = ['_uid' => '*', '_mbox' => 'INBOX', '_search' => '1234567890'];
        $_REQUEST = $_POST;
        $_SESSION['search'] = 'fake-search-set';
        $_SESSION['search_request'] = 'another-search-request';

        self::mockStorage()
            ->registerFunction('set_folder')
            ->registerFunction('set_page')
            ->registerFunction('set_threading');

        $this->runAndAssert($action, OutputJsonMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertIsArray($result);
        $this->assertStringContainsString('display_message', $result['exec']);
        $this->assertStringContainsString('"error"', $result['exec']);

        unset($_SESSION['search'], $_SESSION['search_request']);

        // An action is not required, a plain request is redirected to the folder
        foreach (['', 'compose'] as $act) {
            $action = new \rcmail_action_mail_index();
            $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', $act);

            $_POST = [];
            $_GET = ['_mbox' => 'INBOX', '_search' => '1234567890'];
            $_REQUEST = $_GET;

            self::mockStorage()
                ->registerFunction('set_folder')
                ->registerFunction('set_page')
                ->registerFunction('set_threading')
                ->registerFunction('get_folder', 'INBOX');

            $this->runAndAssert($action, OutputHtmlMock::E_REDIRECT);
        }

        // In addressbook actions _search is not a message search, they are not affected
        foreach (['autocomplete', 'list-contacts', 'search-contacts'] as $act) {
            $action = new \rcmail_action_mail_index();
            $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', $act);

            $_GET = [];
            $_POST = ['_mbox' => 'INBOX', '_search' => 'some search string'];
            $_REQUEST = $_POST;

            self::mockStorage()
                ->registerFunction('set_folder')
                ->registerFunction('set_page')
                ->registerFunction('set_threading');

            $this->runAndAssert($action, null);

            $this->assertNull($output->getOutput(), "Action '{$act}' was aborted");
        }
    }

    /**
     * Test message_list_smart_column_name() method
     */
    public function test_message_list_smart_column_name()
    {
        $action = new \rcmail_action_mail_index();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'list');

        $output->set_env('mailbox', 'INBOX');
        $this->assertSame('from', $action->message_list_smart_column_name());

        $output->set_env('mailbox', 'Drafts');
        $this->assertSame('to', $action->message_list_smart_column_name());

        $output->set_env('mailbox', 'Drafts/Subfolder');
        $this->assertSame('to', $action->message_list_smart_column_name());

        $output->set_env('mailbox', 'Sent');
        $this->assertSame('to', $action->message_list_smart_column_name());

        $output->set_env('mailbox', 'Sent/Subfolder');
        $this->assertSame('to', $action->message_list_smart_column_name());
    }

    /**
     * Test message_list() method
     */
    public function test_message_list()
    {
        $action = new \rcmail_action_mail_index();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', 'list');

        self::mockStorage()->registerFunction('get_folder', 'INBOX');

        $result = $action->message_list([]);

        $this->assertMatchesRegularExpression('/^<table id="rcubemessagelist".*<\/table>$/', $result);
        $listcols = ['threads', 'subject', 'status', 'fromto', 'date', 'size', 'flag', 'attachment'];
        $this->assertSame($listcols, $output->get_env('listcols'));
    }

    /**
     * Test js_message_list() method
     */
    public function test_js_message_list()
    {
        $action = new \rcmail_action_mail_index();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'list');

        self::mockStorage()
            ->registerFunction('get_search_set', null)
            ->registerFunction('get_threading', true)
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('get_folder', 'INBOX');

        $action->js_message_list([]);

        $this->assertFalse($output->get_env('multifolder_listing'));
        $commands = $output->getProperty('commands');
        $this->assertCount(1, $commands);
        $this->assertSame('set_message_coltypes', $commands[0][0]);
    }

    /**
     * Test js_message_list() passing the S/MIME type to the list (#10398)
     */
    public function test_js_message_list_smime_type()
    {
        $action = new \rcmail_action_mail_index();
        $output = $this->initOutput(\rcmail_action::MODE_AJAX, 'mail', 'list');

        self::mockStorage()
            ->registerFunction('get_search_set', null)
            ->registerFunction('get_threading', false)
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('get_folder', 'INBOX');

        $_SESSION['sort_col'] = 'date';

        $headers = [];
        foreach ([1 => 'signed-data', 2 => 'enveloped-data', 3 => null] as $uid => $smime_type) {
            $header = new \rcube_message_header();
            $header->uid = $uid;
            $header->size = 1000;
            $header->folder = 'INBOX';
            $header->subject = 'Test';
            $header->from = 'test@example.org';
            $header->date = 'Mon, 1 Jun 2020 10:00:00 +0000';
            $header->ctype = 'application/pkcs7-mime';
            $header->smime_type = $smime_type;
            $headers[] = $header;
        }

        $action->js_message_list($headers);

        $rows = array_values(array_filter($output->getProperty('commands'), static fn ($cmd) => $cmd[0] == 'add_message_row'));
        $this->assertCount(3, $rows);

        // command arguments: uid, columns, flags
        $this->assertSame([1, 'application/pkcs7-mime', 'signed-data'], [$rows[0][1], $rows[0][3]['ctype'], $rows[0][3]['smime_type']]);
        $this->assertSame([2, 'application/pkcs7-mime', 'enveloped-data'], [$rows[1][1], $rows[1][3]['ctype'], $rows[1][3]['smime_type']]);
        $this->assertSame([3, 'application/pkcs7-mime'], [$rows[2][1], $rows[2][3]['ctype']]);
        $this->assertArrayNotHasKey('smime_type', $rows[2][3]);
    }

    /**
     * Test options_menu_link() method
     */
    public function test_options_menu_link()
    {
        $action = new \rcmail_action_mail_index();
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $link = $action->options_menu_link(['icon' => 'ico.png']);

        $expected = '<a href="#list-options" onclick="return rcmail.command(\'menu-open\', \'messagelistmenu\', this, event)"'
            . ' class="listmenu" id="listmenulink" title="List options..." tabindex="0">'
            . '<img src="static.php/ico.png" alt="List options..."></a>';

        $this->assertSame($expected, $link);
    }

    /**
     * Test messagecount_display() method
     */
    public function test_messagecount_display()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test get_messagecount_text() method
     */
    public function test_get_messagecount_text()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test send_unread_count() method
     */
    public function test_send_unread_count()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test check_safe() method
     */
    public function test_check_safe()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test part_image_type() method
     */
    public function test_part_image_type()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test address_string() method
     */
    public function test_address_string()
    {
        $action = new \rcmail_action_mail_index();

        $this->assertNull($action->address_string(''));

        $result = $action->address_string('test@domain.com');
        $expected = '<span class="adr"><span title="test@domain.com" class="rcmContactAddress">test@domain.com</span></span>';

        $this->assertSame($expected, $result);

        $result = $action->address_string('test@domain.com', null, true, true);
        $expected = '<span class="adr"><a href="mailto:test@domain.com" class="rcmContactAddress" '
            . 'onclick="return rcmail.command(\'compose\',\'test@domain.com\',this)" title="test@domain.com">'
            . 'test@domain.com</a><a href="#add" title="Add to address book" class="rcmaddcontact" '
            . 'onclick="return rcmail.command(\'add-contact\',\'test@domain.com\',this)"></a></span>';

        $this->assertSame($expected, $result);

        setProperty($action, 'PRINT_MODE', true);

        $result = $action->address_string('test@domain.com');
        $expected = '<span class="adr">&lt;test@domain.com&gt;</span>';

        $this->assertSame($expected, $result);
    }

    /**
     * Test the fraud warning in address_string()
     */
    #[DataProvider('provide_address_string_fraud_warning_cases')]
    public function test_address_string_fraud_warning($name, $expected)
    {
        $action = new \rcmail_action_mail_index();
        setProperty($action, 'PRINT_MODE', false);

        $result = $action->address_string('"' . $name . '" <noreply@domain.com>', null, false, null, 'UTF-8');

        $this->assertSame($expected, str_contains($result, 'suspicious-address-warning'));
    }

    public static function provide_address_string_fraud_warning_cases(): iterable
    {
        return [
            // a username in parentheses
            ['John Doe', false],
            ['John Doe (@john)', false],
            ['Some Bot (@project_426_bot_110cc5a)', false],
            ['(@john-doe)', false],
            // an email address, or something that looks like it
            ['valid@email.addr', true],
            ['valid＠email.addr', true],
            ['valid﹫email.addr', true],
            ['Bugzilla@Mozilla', true],
            ['valid @email.addr', true],
            ['valid(@email)', true],
            ['valid (@email).addr', true],
            ['valid (@email.addr)', true],
            ['valid (＠email)', true],
            ['valid@email.addr (@john)', true],
        ];
    }

    /**
     * Test attachment_name() method
     */
    public function test_attachment_name()
    {
        $action = new \rcmail_action_mail_index();
        $part = new \rcube_message_part();
        $part->mime_id = '1';

        $part->mimetype = 'text/html';
        $this->assertSame('HTML Message', $action->attachment_name($part));

        $part->mimetype = 'application/pdf';
        $this->assertSame('Part 1.pdf', $action->attachment_name($part));

        $part->filename = 'test.pdf';
        $this->assertSame('test.pdf', $action->attachment_name($part));
    }

    /**
     * Test search_filter() method
     */
    public function test_search_filter()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test search_interval() method
     */
    public function test_search_interval()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test message_error() method
     */
    public function test_message_error()
    {
        $this->markTestIncomplete();
    }

    /**
     * Test message_import_form() method
     */
    public function test_message_import_form()
    {
        $action = new \rcmail_action_mail_index();
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $result = $action->message_import_form(['id' => 'uploadform']);

        $this->assertMatchesRegularExpression('/<form [^>]*name="importform"/', $result);
        $this->assertSame(1, preg_match('/<input [^>]*name="_file\[\]"[^>]*>/', $result, $input));
        $this->assertStringContainsString('type="file"', $input[0]);
        $this->assertSame(1, preg_match('/ accept="([^"]+)"/', $input[0], $accept));

        $expected = ['.eml', '.mbox', '.msg', '.txt', 'message/rfc822', 'text/*'];
        if (class_exists('ZipArchive', false)) {
            $expected = array_merge($expected, ['.zip', 'application/zip', 'application/x-zip']);
        }

        // Every file type is a separate item of the comma-separated list
        $this->assertSame($expected, explode(',', $accept[1]));
    }

    /**
     * Helper method to create a HTML message part object
     */
    protected function get_html_part($body = null)
    {
        $part = new \rcube_message_part();
        $part->ctype_primary = 'text';
        $part->ctype_secondary = 'html';
        $part->body = $body ? file_get_contents(TESTS_DIR . $body) : null;
        $part->replaces = [];

        return $part;
    }

    /**
     * Class constructor
     */
    public function test_class()
    {
        $object = new \rcmail_action_mail_index();

        $this->assertInstanceOf(\rcmail_action::class, $object);
    }

    /**
     * Test sanitization of a "normal" html message
     */
    public function test_html()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $part = $this->get_html_part('src/htmlbody.txt');
        $part->replaces = ['ex1.jpg' => 'part_1.2.jpg', 'ex2.jpg' => 'part_1.2.jpg'];

        $params = ['container_id' => 'foo', 'safe' => false];

        // render HTML in normal mode
        $html = \rcmail_action_mail_index::print_body($part->body, $part, $params);

        $this->assertMatchesRegularExpression('/src="' . $part->replaces['ex1.jpg'] . '"/', $html, 'Replace reference to inline image');
        $this->assertMatchesRegularExpression('#background="static.php/program/resources/blocked.gif"#', $html, 'Replace external background image');
        $this->assertDoesNotMatchRegularExpression('/ex3.jpg/', $html, 'No references to external images');
        $this->assertDoesNotMatchRegularExpression('/<meta [^>]+>/', $html, 'No meta tags allowed');
        $this->assertDoesNotMatchRegularExpression('/<form [^>]+>/', $html, 'No form tags allowed');
        $this->assertMatchesRegularExpression('/Subscription form/', $html, 'Include <form> contents');
        $this->assertMatchesRegularExpression('/<!-- link ignored -->/', $html, 'No external links allowed');
        $this->assertMatchesRegularExpression('/<a[^>]+ target="_blank"/', $html, 'Set target to _blank');
        // $this->assertTrue($GLOBALS['REMOTE_OBJECTS'], "Remote object detected");

        // render HTML in safe mode
        $params['safe'] = true;
        $html = \rcmail_action_mail_index::print_body($part->body, $part, $params);

        $this->assertMatchesRegularExpression('/<style [^>]+>/', $html, 'Allow styles in safe mode');
        $this->assertMatchesRegularExpression('#src="http://evilsite.net/mailings/ex3.jpg"#', $html, 'Allow external images in HTML (safe mode)');
        $this->assertMatchesRegularExpression("#url\\((&quot;|')?http://evilsite.net/newsletter/image/bg/bg-64.jpg(&quot;|')?\\)#", $html, 'Allow external images in CSS (safe mode)');
        $css = '<link rel="stylesheet" .+_action=modcss.+_u=[a-z0-9]{16}';
        $this->assertMatchesRegularExpression('#' . $css . '#Ui', $html, 'Filter (anonymized) external stylesheets with utils/modcss.php');
    }

    /**
     * Test the elimination of some trivial XSS vulnerabilities
     */
    public function test_html_xss()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $part = $this->get_html_part('src/htmlxss.txt');
        $params = ['container_id' => 'foo', 'safe' => true];
        $html = \rcmail_action_mail_index::print_body($part->body, $part, $params);

        $this->assertDoesNotMatchRegularExpression('/src="skins/', $html, 'Remove local references');
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+/', $html, 'Remove on* attributes');
        $this->assertStringNotContainsString('onload', $html, 'Handle invalid style');
        $this->assertDoesNotMatchRegularExpression('/onclick="return rcmail.command(\'compose\',\'xss@somehost.net\',this)"/', $html, 'Clean mailto links');
        $this->assertDoesNotMatchRegularExpression('/alert/', $html, 'Remove alerts');
    }

    /**
     * Test HTML sanitization to fix the CSS Expression Input Validation Vulnerability
     * reported at http://www.securityfocus.com/bid/26800/
     */
    public function test_html_xss2()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $part = $this->get_html_part('src/BID-26800.txt');
        $params = ['container_id' => 'dabody', 'safe' => true];
        $washed = \rcmail_action_mail_index::print_body($part->body, $part, $params);

        $this->assertDoesNotMatchRegularExpression('/alert|expression|javascript|xss/', $washed, 'Remove evil style blocks');
        $this->assertDoesNotMatchRegularExpression('/font-style:italic/', $washed, 'Allow valid styles');
    }

    /**
     * Test the elimination of some XSS vulnerabilities
     */
    public function test_html_xss3()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        // #1488850
        $html = '<p><a href="data:text/html,&lt;script&gt;alert(document.cookie)&lt;/script&gt;">Firefox</a>'
            . '<a href="vbscript:alert(document.cookie)">Internet Explorer</a></p>';
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => true], []);

        $this->assertDoesNotMatchRegularExpression('/data:text/', $washed, 'Remove data:text/html links');
        $this->assertDoesNotMatchRegularExpression('/vbscript:/', $washed, 'Remove vbscript: links');
    }

    /**
     * Test the elimination of some XSS vulnerabilities
     */
    public function test_html_xss4()
    {
        // Note: The issue reproducible using PHP < 8.4 and libxml2 <= 2.13

        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $html = '<html><body>'
            . '<a xmlns:é="urn:x" é:alt="A onclick=alert(document.domain) B" href="http://e.example/">link</a>'
            . '</body></html>';
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => true], []);

        $this->assertStringContainsString('<a href="http://e.example/" target="_blank" rel="noopener noreferrer">', $washed);

        $html = '<body xmlns:é="u" é:alt="A onanimationstart=alert(document.domain) B" style="animation:spinner-grow 0.05s">'
            . '<svg xmlns="http://www.w3.org/2000/svg"><text>X</text></svg></body>';
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => true], []);

        $this->assertStringNotContainsString('onanimationstart', $washed);
        $this->assertStringNotContainsString('alert', $washed);
    }

    /**
     * Test that HTML sanitization does not change attribute (evil) values
     */
    public function test_html_body_attributes()
    {
        $part = $this->get_html_part();
        $part->body = '<body title="bgcolor=foo" name="bar style=animation-name:progress-bar-stripes onanimationstart=alert(origin) foo=bar">Foo</body>';

        $params = ['safe' => true, 'add_comments' => false];
        $washed = \rcmail_action_mail_index::print_body($part->body, $part, $params);

        $this->assertSame(str_replace('body', 'div', $part->body), $washed);

        $params['inline_html'] = false;
        $washed = \rcmail_action_mail_index::print_body($part->body, $part, $params);

        $this->assertSame('<html><head></head>' . $part->body . '</html>', $washed);
    }

    /**
     * Test evil/invalid code in body attributes
     */
    public function test_html_body_attributes_invalid()
    {
        $params = ['safe' => true, 'add_comments' => false];
        $part = $this->get_html_part();

        $part->body = '<body background="http://x.hi/a);position:fixed;background:red">Foo</body>';
        $washed = \rcmail_action_mail_index::print_body($part->body, $part, $params);
        $this->assertSame('<div>Foo</div>', $washed);

        $part->body = '<body bgcolor="red;position:fixed">Foo</body>';
        $washed = \rcmail_action_mail_index::print_body($part->body, $part, $params);
        $this->assertSame('<div>Foo</div>', $washed);
    }

    /**
     * All HTML parts of a message share one CSS budget, each message has its own
     */
    public function test_wash_html_css_budget()
    {
        \rcube_css_sanitizer::reset_budget();

        // A normal message is far below the budget
        $html = '<style>p { color: red; margin: 0 auto; } @media (max-width: 600px) { .c { width: 100% !important; } }</style>'
            . '<p class="c" style="font-family: Arial, sans-serif; padding: 4px 8px">x</p>';
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false, 'css_prefix' => 'v1'], []);
        $this->assertStringContainsString('p { color: red; margin: 0 auto; }', $washed);
        $this->assertStringContainsString('style="font-family: Arial, sans-serif; padding: 4px 8px"', $washed);

        for ($i = 0; $i < 20; $i++) {
            $this->assertSame($washed, \rcmail_action_mail_index::wash_html($html, ['safe' => false, 'css_prefix' => 'v1'], []));
        }

        // Parts with large style sheets use it up
        $large = '<style>p { color: blue; x: ' . str_repeat('x', 100000) . '; }</style>';
        $parts = [];
        for ($i = 0; $i < 10; $i++) {
            $parts[] = \rcmail_action_mail_index::wash_html($large, ['safe' => false, 'css_prefix' => 'v1'], []);
        }

        $this->assertStringContainsString('p { color: blue; }', $parts[0]);
        $this->assertStringNotContainsString('color: blue', $parts[9]);

        // The next message starts with a new budget
        self::mockStorage()
            ->registerFunction('get_folder', 'INBOX')
            ->registerFunction('set_folder', true)
            ->registerFunction('set_options', true)
            ->registerFunction('get_message', false);

        new \rcube_message('1');

        $this->assertSame($parts[0], \rcmail_action_mail_index::wash_html($large, ['safe' => false, 'css_prefix' => 'v1'], []));
    }

    /**
     * Remote content dropped from a style element counts as blocked remote content
     */
    public function test_wash_html_style_remote_content()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');
        $html = '<style>p { background-image: src("http://example.com/a.png"); color: red; }</style><p>x</p>';

        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringContainsString('<style type="text/css">p { color: red; }</style>', $washed);
        $this->assertTrue($remote->getValue());

        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => true], []);

        $this->assertStringContainsString('p { background-image: url("http://example.com/a.png"); color: red; }', $washed);
        $this->assertFalse($remote->getValue());

        // Nothing blocked
        \rcmail_action_mail_index::wash_html('<style>p { color: red; }</style><p>x</p>', ['safe' => false], []);
        $this->assertFalse($remote->getValue());
    }

    /**
     * A remote url() in a style element drops only its declaration, the other rules are kept
     */
    public function test_wash_html_style_remote_url()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');
        $html = '<style>p { color: red; } div { background: url(http://example.com/bg.png) #fff; margin: 0; }</style><p>x</p>';

        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringContainsString('<style type="text/css">p { color: red; } div { margin: 0; }</style>', $washed);
        $this->assertStringNotContainsString('example.com', $washed);
        $this->assertTrue($remote->getValue());

        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => true], []);

        $this->assertStringContainsString('div { background: url("http://example.com/bg.png") #fff; margin: 0; }', $washed);
        $this->assertFalse($remote->getValue());
    }

    /**
     * A style element left without rules is dropped, a remote URL in it counts as blocked remote content
     */
    public function test_wash_html_style_empty()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');
        $html = '<style>body { background-image: url(http://example.com/bg.png); } @media print { p { x: y; } }</style><p>x</p>';

        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringNotContainsString('<style', $washed);
        $this->assertStringNotContainsString('example.com', $washed);
        $this->assertTrue($remote->getValue());

        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => true], []);

        $this->assertStringContainsString('<style type="text/css">body { background-image: url("http://example.com/bg.png"); }</style>', $washed);
        $this->assertFalse($remote->getValue());
    }

    /**
     * Unsafe CSS in a style element is dropped by the CSS sanitizer, the other rules are kept
     */
    public function test_wash_html_style_unsafe_css()
    {
        $html = '<style>@import url(http://example.com/a.css); @import "http://example.com/b.css";'
            . ' p { color: red; left: expression(alert(1)); behavior: url(a.htc); background: url(javascript:alert(1)); }'
            . ' html { scroll-behavior: smooth; }</style><p>x</p>';

        foreach ([false, true] as $safe) {
            $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => $safe], []);

            $this->assertStringContainsString('<style type="text/css">p { color: red; } html { scroll-behavior: smooth; }</style>', $washed);
            $this->assertDoesNotMatchRegularExpression('/import|expression|alert|htc|example/', $washed);
        }
    }

    /**
     * Selectors of the html element are dropped in the message container, a remote URL in them counts as blocked remote content
     */
    public function test_wash_html_style_html_selectors()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');
        $html = '<style>html { background: url(http://example.com/a.png); } html, body { margin: 0; } p { color: red; }</style><p>x</p>';

        foreach ([false, true] as $safe) {
            $washed = \rcmail_action_mail_index::wash_html($html, ['container_id' => 'foo', 'safe' => $safe], []);

            $this->assertStringContainsString('<style type="text/css">#foo { margin: 0; } #foo p { color: red; }</style>', $washed);
            $this->assertStringNotContainsString('example.com', $washed);
            $this->assertSame(!$safe, $remote->getValue());
        }
    }

    /**
     * Rules dropped as a whole (@layer, media features of older browsers): a remote URL in them counts as blocked remote content
     */
    public function test_wash_html_style_dropped_rules()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');
        $rules = [
            '@layer a { p { background: url(http://example.com/a.png); } }',
            '@media (-webkit-min-device-pixel-ratio: 2) { p { background: url(http://example.com/a.png); } }',
        ];

        foreach ($rules as $rule) {
            foreach ([false, true] as $safe) {
                $washed = \rcmail_action_mail_index::wash_html("<style>{$rule} p { color: red; }</style><p>x</p>", ['safe' => $safe], []);

                $this->assertStringContainsString('<style type="text/css">p { color: red; }</style>', $washed);
                $this->assertStringNotContainsString('example.com', $washed);
                $this->assertSame(!$safe, $remote->getValue());
            }
        }
    }

    /**
     * "<!--" and "-->" in a style element are ignored between rules, a rule in a block that starts with one is dropped
     */
    public function test_wash_html_style_html_comments()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');
        $html = "<style><!--\np { color: red; }\n@media screen {\n<!--\ni { background: url(http://example.com/a.png); }\n}\n--></style>"
            . '<p>x</p>';

        foreach ([false, true] as $safe) {
            $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => $safe], []);

            $this->assertStringContainsString('<style type="text/css">p { color: red; }</style>', $washed);
            $this->assertStringNotContainsString('example.com', $washed);
            $this->assertSame(!$safe, $remote->getValue());
        }
    }

    /**
     * A browser does not decode entities in a style element, the CSS parser handles CSS escapes and comments
     */
    public function test_wash_html_style_decoding()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');

        // Quotes, "<", ">" and "&" are text in a style element, rcube_washtml's HTML encoding is undone once
        $html = '<style>p { font-family: "Times New Roman", serif; } p::before { content: "</b> & <i>"; }'
            . ' i { font-family: &quot;Times New Roman&quot;, serif; } i::before { content: "&lt;b&gt;/* x */"; }</style><p>x</p>';
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringContainsString('<style type="text/css">p { font-family: "Times New Roman", serif; }'
            . ' p::before { content: "\3c /b\3e  \26  \3c i\3e "; } i::before { content: "\26 lt;b\26 gt;/* x */"; }</style>', $washed);
        $this->assertFalse($remote->getValue());

        // An escaped url() is a URL, with an entity in its name it is not
        $html = '<style>p { background: u\72l(http://example.com/a.png); color: red; }</style><p>x</p>';
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringContainsString('<style type="text/css">p { color: red; }</style>', $washed);
        $this->assertTrue($remote->getValue());

        $html = '<style>p { background: &#x75;rl(http://example.com/a.png); color: red; }</style><p>x</p>';
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringContainsString('<style type="text/css">p { color: red; }</style>', $washed);
        $this->assertFalse($remote->getValue());
    }

    /**
     * A new line ends a string in a style attribute, so a URL after it is a URL, as in a browser
     */
    public function test_wash_html_style_newlines()
    {
        $remote = new \ReflectionProperty(\rcmail_action_mail_index::class, 'REMOTE_OBJECTS');

        $html = "<p style=\"font-family: &quot;x\n; background: url(http://example.com/a.png)\">x</p>";
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringContainsString('<p style="background: url(&quot;static.php/program/resources/blocked.gif&quot;)">x</p>', $washed);
        $this->assertTrue($remote->getValue());

        $html = "<p style=\"font-family: &quot;Times\nNew Roman&quot;, serif;\ncolor:\tred\">x</p>";
        $washed = \rcmail_action_mail_index::wash_html($html, ['safe' => false], []);

        $this->assertStringContainsString('<p>x</p>', $washed);
        $this->assertFalse($remote->getValue());
    }

    /**
     * Test handling css style in HTML in wash_html() method
     */
    public function test_wash_html()
    {
        $html = '<div id="testid" class="testclass">Test</div>'
            . '<style type="text/css">#testid .testclass { color: red; } *.testclass { font-weight: bold; }</style>';
        $opts = ['safe' => false, 'css_prefix' => 'v1', 'add_comments' => false];

        $washed = \rcmail_action_mail_index::wash_html($html, $opts);

        $this->assertStringContainsString('<div id="v1testid" class="v1testclass">', $washed);
        $this->assertStringContainsString('<style type="text/css">#v1testid .v1testclass { color: red; } *.v1testclass { font-weight: bold; }</style>', $washed);
    }

    /**
     * Test handling of body style attributes
     */
    public function test_wash_html_body_style()
    {
        $html = '<body background="http://test.com/image" bgcolor="#fff" style="font-size: 11px" text="#000"><p>test</p></body>';
        $params = ['container_id' => 'foo', 'add_comments' => false, 'safe' => false];
        $washed = \rcmail_action_mail_index::wash_html($html, $params, []);

        $this->assertSame('<div id="foo" style="font-size: 11px; background-image: url(static.php/program/resources/blocked.gif); background-color: #fff; color: #000"><p>test</p></div>', $washed);

        $params['safe'] = true;
        $washed = \rcmail_action_mail_index::wash_html($html, $params, []);

        $this->assertSame('<div id="foo" style="font-size: 11px; background-image: url(http://test.com/image); background-color: #fff; color: #000"><p>test</p></div>', $washed);
    }

    /**
     * Test washtml class on non-unicode characters (#1487813)
     *
     * @group mbstring
     */
    #[Group('mbstring')]
    public function test_washtml_utf8()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $part = $this->get_html_part('src/invalidchars.html');
        $washed = \rcmail_action_mail_index::print_body($part->body, $part);

        $this->assertMatchesRegularExpression('/<p>(символ|симол)<\/p>/', $washed, 'Remove non-unicode characters from HTML message body');
    }

    /**
     * Test inserting meta tag with required charset definition
     */
    public function test_meta_insertion()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $meta = '<meta charset="' . RCUBE_CHARSET . '" />';
        $args = [
            'inline_html' => false,
            'html_elements' => ['html', 'body', 'meta', 'head'],
            'html_attribs' => ['charset'],
        ];

        $body = '<html><head><meta charset="iso-8859-1_X"></head><body>Test1<br>Test2';
        $washed = \rcmail_action_mail_index::wash_html($body, $args);
        $this->assertStringContainsString("<html><head>{$meta}</head><body>Test1", $washed, 'Meta tag insertion (1)');

        $body = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=ISO-8859-1" /></head><body>Test1<br>Test2';
        $washed = \rcmail_action_mail_index::wash_html($body, $args);
        $this->assertStringContainsString("<html><head>{$meta}</head><body>Test1", $washed, 'Meta tag insertion (2)');

        $body = 'Test1<br>Test2';
        $washed = \rcmail_action_mail_index::wash_html($body, $args);
        $this->assertTrue(str_starts_with($washed, "<html><head>{$meta}</head>"), 'Meta tag insertion (3)');

        $body = '<html>Test1<br>Test2';
        $washed = \rcmail_action_mail_index::wash_html($body, $args);
        $this->assertTrue(str_starts_with($washed, "<html><head>{$meta}</head>"), 'Meta tag insertion (4)');

        $body = '<html><head></head>Test1<br>Test2';
        $washed = \rcmail_action_mail_index::wash_html($body, $args);
        $this->assertTrue(str_starts_with($washed, "<html><head>{$meta}</head>"), 'Meta tag insertion (5)');

        $body = '<html><head></head><body>Test1<br>Test2<meta charset="utf-8"></body>';
        $washed = \rcmail_action_mail_index::wash_html($body, $args);
        $this->assertTrue(str_starts_with($washed, "<html><head>{$meta}</head>"), 'Meta tag insertion (6)');
        $this->assertTrue(strpos($washed, 'Test2</body>') > 0, 'Meta tag insertion (7)');
    }

    /**
     * Test links pattern replacements in plaintext messages
     */
    public function test_plaintext()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $part = new \rcube_message_part();
        $part->ctype_primary = 'text';
        $part->ctype_secondary = 'plain';
        $part->body = quoted_printable_decode(file_get_contents(TESTS_DIR . 'src/plainbody.txt'));
        $html = \rcmail_action_mail_index::print_body($part->body, $part, ['safe' => true]);

        $this->assertMatchesRegularExpression(
            '/<a href="mailto:nobody@roundcube.net" onclick="return rcmail.command\(\'compose\',\'nobody@roundcube.net\',this\)">nobody@roundcube.net<\/a>/',
            $html,
            'Mailto links with onclick'
        );
        $this->assertMatchesRegularExpression(
            '#<a rel="noreferrer noopener" target="_blank" href="http://www.apple.com/legal/privacy">http://www.apple.com/legal/privacy</a>#',
            $html,
            'Links with target=_blank'
        );
        $this->assertMatchesRegularExpression(
            '#\[<a rel="noreferrer noopener" target="_blank" href="http://example.com/\?tx\[a\]=5">http://example.com/\?tx\[a\]=5</a>\]#',
            $html,
            'Links with square brackets'
        );
    }

    /**
     * Test mailto links in html messages
     */
    public function test_mailto()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $part = $this->get_html_part('src/mailto.txt');
        $params = ['container_id' => 'foo', 'safe' => false];

        // render HTML in normal mode
        $html = \rcmail_action_mail_index::print_body($part->body, $part, $params);

        $mailto = '<a href="mailto:me@me.com"'
            . ' onclick="return rcmail.command(\'compose\',\'me@me.com?subject=this is the subject&amp;body=this is the body\',this)" rel="noreferrer">e-mail</a>';

        $this->assertMatchesRegularExpression('|' . preg_quote($mailto, '|') . '|', $html, 'Extended mailto links');
    }

    /**
     * Test the elimination of HTML comments
     */
    public function test_html_comments()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $part = $this->get_html_part('src/htmlcom.txt');
        $washed = \rcmail_action_mail_index::print_body($part->body, $part, ['safe' => true]);

        // #1487759
        $this->assertMatchesRegularExpression('|<p>test1</p>|', $washed, 'Buggy HTML comments');
        // but conditional comments (<!--[if ...) should be removed
        $this->assertDoesNotMatchRegularExpression('|<p>test2</p>|', $washed, 'Conditional HTML comments');
    }

    /**
     * Test link attribute modifications
     */
    public function test_html_links()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        // disable relative links
        $html = '<a href="/">test</a>';
        $body = \rcmail_action_mail_index::print_body($html, $this->get_html_part(), ['safe' => false, 'plain' => false]);

        $this->assertStringNotContainsString('href="/"', $body);
        $this->assertStringContainsString('<a>', $body);

        $html = '<a href="https://roundcube.net">test</a>';
        $body = \rcmail_action_mail_index::print_body($html, $this->get_html_part(), ['safe' => false, 'plain' => false]);

        // allow external links, add target and noreferrer
        $this->assertStringContainsString('<a href="https://roundcube.net"', $body);
        $this->assertStringContainsString(' target="_blank"', $body);
        $this->assertStringContainsString(' rel="noopener noreferrer"', $body);
    }

    /**
     * Test potential XSS with invalid attributes
     */
    public function test_html_link_xss()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', '');

        $html = '<a style="x:><img src=x onerror=alert(1)//">test</a>';
        $body = \rcmail_action_mail_index::print_body($html, $this->get_html_part(), ['safe' => false, 'plain' => false]);

        $this->assertStringNotContainsString('onerror=alert(1)//">test', $body);
        $this->assertStringContainsString('<a>test</a>', $body);
    }

    /**
     * Test supported_mimetypes() method
     */
    public function test_supported_mimetypes()
    {
        $this->markTestIncomplete();
    }
}
