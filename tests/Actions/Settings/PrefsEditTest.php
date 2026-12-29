<?php

namespace Roundcube\Tests\Actions\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputHtmlMock;

/**
 * Test class to test rcmail_action_settings_prefs_edit
 */
class PrefsEditTest extends ActionTestCase
{
    /**
     * Test run() method
     */
    public function test_run()
    {
        $action = new \rcmail_action_settings_prefs_edit();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'settings', 'edit-prefs');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        $_GET['_section'] = 'general';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertSame('settingsedit', $output->template);
        $this->assertSame('Preferences', $output->getProperty('pagetitle'));
        $this->assertTrue(stripos($result, '<!DOCTYPE html>') === 0);
        $this->assertStringContainsString("rcmail.gui_object('editform', 'form')", $result);
    }

    /**
     * Test the draft autosave options with a value that is not one of the predefined intervals (#10468)
     *
     * @dataProvider provide_run_draft_autosave_cases
     */
    #[DataProvider('provide_run_draft_autosave_cases')]
    public function test_run_draft_autosave($configured, $selected, $options)
    {
        $rcmail = \rcmail::get_instance();
        $original = $rcmail->config->get('draft_autosave');
        $rcmail->config->set('draft_autosave', $configured);

        $action = new \rcmail_action_settings_prefs_edit();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'settings', 'edit-prefs');

        $_GET['_section'] = 'compose';

        try {
            $this->runAndAssert($action, OutputHtmlMock::E_EXIT);
        } finally {
            $rcmail->config->set('draft_autosave', $original);
        }

        $result = $output->getOutput();

        $this->assertSame(1, preg_match('/<select [^>]*name="_draft_autosave"[^>]*>(.*?)<\/select>/s', $result, $select));
        $this->assertGreaterThan(0, preg_match_all('/<option value="(\d+)"( selected(?:="selected")?)?>/', $select[1], $found, \PREG_SET_ORDER));
        $this->assertSame($options, array_map(static fn ($option) => (int) $option[1], $found));
        $this->assertSame([$selected], array_values(array_map(static fn ($option) => (int) $option[1], array_filter($found, static fn ($option) => !empty($option[2])))));
    }

    /**
     * Data for test_run_draft_autosave()
     */
    public static function provide_run_draft_autosave_cases(): iterable
    {
        return [
            'never' => [0, 0, [0, 60, 180, 300, 600]],
            'predefined value' => [300, 300, [0, 60, 180, 300, 600]],
            'value below the list' => [30, 30, [0, 30, 60, 180, 300, 600]],
            'value between entries' => [240, 240, [0, 60, 180, 240, 300, 600]],
            'value above the list' => [900, 900, [0, 60, 180, 300, 600, 900]],
        ];
    }
}
