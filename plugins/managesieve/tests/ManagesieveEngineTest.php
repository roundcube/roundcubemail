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

        // The links of rule and action rows (add, delete, move, advanced options, fill in
        // my addresses) must not follow their href="#", because that scrolls the form to the top
        preg_match_all('/<a href="#"[^>]* onclick="([^"]*)"/', $result, $matches);
        $this->assertCount(8, $matches[1]);
        foreach ($matches[1] as $onclick) {
            $this->assertStringEndsWith('; return false', $onclick);
        }

        // TODO: Test it for real
    }

    /**
     * Test move buttons of action rows
     */
    public function test_action_div_move_buttons()
    {
        $rcube = \rcube::get_instance();
        $this->initOutput(\rcmail_action::MODE_HTTP, 'settings', 'managesieve');

        $storage = self::mockStorage();
        for ($i = 0; $i < 3; $i++) {
            $storage->registerFunction('list_folders_subscribed', ['INBOX'])
                ->registerFunction('mod_folder', 'INBOX')
                ->registerFunction('folder_attributes', []);
        }

        $plugin = new \managesieve($rcube->plugins);
        $engine = new \rcube_sieve_engine($plugin);

        setProperty($engine, 'exts', ['fileinto']);
        setProperty($engine, 'script', [
            ['actions' => [['type' => 'keep'], ['type' => 'discard'], ['type' => 'stop']]],
        ]);

        $result = [];
        foreach ([0, 1, 2] as $id) {
            preg_match_all('/class="button (move[a-z ]+)"/', $engine->action_div(0, $id), $matches);
            $result[] = $matches[1];
        }

        $expected = [
            ['moveup disabled', 'movedown'],
            ['moveup', 'movedown'],
            ['moveup', 'movedown disabled'],
        ];

        $this->assertSame($expected, $result);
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
