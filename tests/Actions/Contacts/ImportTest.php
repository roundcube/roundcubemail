<?php

namespace Roundcube\Tests\Actions\Contacts;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputHtmlMock;

/**
 * Test class to test rcmail_action_contacts_import
 */
class ImportTest extends ActionTestCase
{
    /**
     * Test run() method
     */
    public function test_run_init()
    {
        $action = new \rcmail_action_contacts_import();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'contacts', 'import');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        self::initDB('contacts');

        $_GET = [];

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $result = $output->getOutput();

        $this->assertSame('contactimport', $output->template);
        $this->assertSame('Import contacts', $output->getProperty('pagetitle'));
        $this->assertTrue(stripos($result, '<!DOCTYPE html>') === 0);
        $this->assertStringContainsString('name="_csv_charset"', $result);
        $this->assertStringContainsString('value="SJIS-win"', $result);
        $this->assertTrue(str_contains($result, "rcmail.gui_object('importform', 'rcmImportForm');"));
    }

    public function test_mapped_csv_uses_the_charset_selected_on_upload()
    {
        $action = new \rcmail_action_contacts_import();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'contacts', 'import');
        self::initDB('contacts');

        $path = \rcube_utils::temp_filename('csvimpt');
        $csv = "Name,Email\n山田太郎,example@example.org\n";
        file_put_contents($path, mb_convert_encoding($csv, 'SJIS-win', 'UTF-8'));

        try {
            $_SESSION['contactcsvimport'] = [
                'files' => [$path],
                'params' => ['target' => '0', 'replace' => false, 'with_groups' => 0, 'csv_charset' => 'SJIS-win'],
            ];
            $_POST = ['_map' => ['name', 'email:home'], '_skip_header' => '1'];

            $this->runAndAssert($action, OutputHtmlMock::E_EXIT);
            $this->assertStringContainsString('山田太郎', $output->getOutput());
        } finally {
            unset($_SESSION['contactcsvimport']);
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Test run() method
     */
    public function test_run_steps()
    {
        // TODO: Test all import steps
        $this->markTestIncomplete();
    }
}
