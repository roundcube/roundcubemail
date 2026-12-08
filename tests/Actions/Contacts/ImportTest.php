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
        $this->assertTrue(str_contains($result, "rcmail.gui_object('importform', 'rcmImportForm');"));
    }

    /**
     * Test that concurrent CSV import runs keep their state separately
     */
    public function test_run_csv_map_concurrent_runs()
    {
        $action = new \rcmail_action_contacts_import();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'contacts', 'import');

        self::initDB('contacts');

        $params = ['replace' => false, 'target' => '0', 'with_groups' => 0];
        $map = ['source' => ['Email'], 'destination' => ['email']];

        // State of two import runs waiting at the field mapping step
        $_SESSION['contactcsvimport'] = [
            'run-a' => [
                'files' => [$this->createTempFile("Email\nimport-a@example.org\n")],
                'params' => $params,
                'map' => $map,
            ],
            'run-b' => [
                'files' => [$this->createTempFile("Email\nimport-b@example.org\n")],
                'params' => $params,
                'map' => $map,
            ],
        ];

        $_GET = [];
        $_POST = ['_importid' => 'run-b', '_map' => ['email'], '_skip_header' => '1'];

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $result = $output->getOutput();

        // Only the contact of the finished run is imported, the other run stays untouched
        $this->assertStringContainsString('import-b@example.org', $result);
        $this->assertStringNotContainsString('import-a@example.org', $result);
        $this->assertArrayNotHasKey('run-b', $_SESSION['contactcsvimport']);
        $this->assertArrayHasKey('run-a', $_SESSION['contactcsvimport']);
        $this->assertSame($params, $_SESSION['contactcsvimport']['run-a']['params']);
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
