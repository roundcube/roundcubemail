<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Roundcube\Tests\ActionTestCase;

use function Roundcube\Tests\invokeMethod;
use function Roundcube\Tests\setProperty;

class ManagesieveEngineTest extends ActionTestCase
{
    /**
     * Test filter_form()
     */
    public function test_filter_form()
    {
        $rcube = \rcube::get_instance();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'settings', 'managesieve');

        // Set expected storage function calls/results
        self::mockStorage()
            ->registerFunction('list_folders_subscribed', [
                'INBOX',
                'Test',
            ])
            ->registerFunction('mod_folder', 'Test')
            ->registerFunction('mod_folder', 'Test')
            ->registerFunction('folder_attributes', []);

        $plugin = new \managesieve($rcube->plugins);
        $engine = new \rcube_sieve_engine($plugin);

        setProperty($engine, 'exts', ['copy', 'currentdate', 'date', 'duplicate',
            'editheader', 'enotify', 'envelope', 'fileinto', 'imap4flags', 'index',
            'mime', 'regex', 'reject', 'relational', 'spamtest', 'subaddress',
            'vacation', 'vacation-seconds', 'variables']);

        $result = $engine->filter_form([]);

        $this->assertFalse($output->get_env('rule_disabled'));
        $this->assertTrue(str_starts_with($result, '<form name="filterform"'));
        $this->assertTrue(str_contains($result, '<input type="hidden" name="_action" value="plugin.managesieve-save">'));
        $this->assertTrue(str_contains($result, '<div id="rules">'));
        $this->assertTrue(str_contains($result, '<div id="actions">'));

        // The links of rule and action rows (add, delete, advanced options, fill in my
        // addresses) must not follow their href="#", because that scrolls the form to the top
        preg_match_all('/<a href="#"[^>]* onclick="([^"]*)"/', $result, $matches);
        $this->assertCount(6, $matches[1]);
        foreach ($matches[1] as $onclick) {
            $this->assertStringEndsWith('; return false', $onclick);
        }

        // TODO: Test it for real
    }

    /**
     * Test unpack_fields()
     */
    public function test_unpack_fields()
    {
        $rcube = \rcube::get_instance();
        $plugin = new \managesieve($rcube->plugins);
        $engine = new \rcube_sieve_engine($plugin);

        $_POST = [
            '_name' => 'test',
            '_fields' => json_encode([
                ['_header[0]', 'subject'],
                ['_header[12]', 'from'],
                ['_rule_target[12]', "a\r\nb"],
                ['_action_flags[0][]', '\Seen'],
                ['_action_flags[0][]', '\Flagged'],
                ['_name', 'other'],
                ['_header[1]', ['array']],
                ['_header'],
                'string',
            ]),
        ];

        invokeMethod($engine, 'unpack_fields');

        $expected = [
            '_name' => 'test',
            '_header' => [0 => 'subject', 12 => 'from'],
            '_rule_target' => [12 => "a\r\nb"],
            '_action_flags' => [0 => ['\Seen', '\Flagged']],
        ];

        $this->assertSame($expected, $_POST);

        // A form sent without the _fields input
        invokeMethod($engine, 'unpack_fields');

        $this->assertSame($expected, $_POST);

        $_POST = ['_name' => 'test', '_fields' => 'not json'];

        invokeMethod($engine, 'unpack_fields');

        $this->assertSame(['_name' => 'test'], $_POST);
    }

    /**
     * Test strip_value()
     *
     * @dataProvider provide_strip_value_cases
     */
    #[DataProvider('provide_strip_value_cases')]
    public function test_strip_value($expected, $args)
    {
        $rcube = \rcube::get_instance();

        $plugin = new \managesieve($rcube->plugins);
        $engine = new \rcube_sieve_engine($plugin);

        $this->assertSame($expected, invokeMethod($engine, 'strip_value', $args));
    }

    /**
     * Data sets for strip_value() test
     */
    public static function provide_strip_value_cases(): iterable
    {
        return [
            ['', ['']],
            [' test ', [' test ', true, false]],
            ['test', [' test ', false, true]],
            ['test', ['test<p>']],
            ['test<p>', ['test<p>', true]],
            [['test1', 'test2'], [['test1<p>', 'test2<p>'], false]],
            [['test1<p>', 'test2<p>'], [['test1<p>', 'test2<p>'], true]],
        ];
    }

    /**
     * Test list_input()
     */
    public function test_list_input()
    {
        $rcube = \rcube::get_instance();

        $plugin = new \managesieve($rcube->plugins);
        $engine = new \rcube_sieve_engine($plugin);

        $args = [1, 'n', '<p>'];
        $expected = '<textarea data-type="list" name="_n[1]" style="display:none" id="n1">&lt;p&gt;</textarea>';

        $this->assertSame($expected, invokeMethod($engine, 'list_input', $args));
    }
}
