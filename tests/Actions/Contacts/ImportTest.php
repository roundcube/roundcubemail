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
     * Test that concurrent CSV import runs keep separate session state
     */
    public function test_run_csv_map_concurrent_runs()
    {
        $action = new \rcmail_action_contacts_import();
        $this->initOutput(\rcmail_action::MODE_HTTP, 'contacts', 'import');

        self::initDB('contacts');

        $rcmail = \rcmail::get_instance();
        $rcmail->session->remove('contactcsvimport');
        $_SESSION['language'] = 'en_US';

        $file1 = $this->createTempFile("email,name\nrun1@example.com,Run One\n");
        $file2 = $this->createTempFile("email,name\nrun2@example.com,Run Two\n");

        $_SESSION['contactcsvimport_run1'] = [
            'files' => [$file1],
            'params' => ['replace' => false, 'target' => '0', 'with_groups' => 0],
            'map' => ['source' => ['email', 'name'], 'destination' => ['email:home', 'name']],
        ];
        $_SESSION['contactcsvimport_run2'] = [
            'files' => [$file2],
            'params' => ['replace' => false, 'target' => '0', 'with_groups' => 0],
            'map' => ['source' => ['email', 'name'], 'destination' => ['email:home', 'name']],
        ];

        $_POST = [
            '_map' => ['email:home', 'name'],
            '_importid' => 'run1',
            '_skip_header' => 1,
            '_target' => '0',
        ];

        try {
            $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

            $db = $rcmail->get_dbh();

            $query = $db->query("SELECT email FROM contacts WHERE email = 'run1@example.com'");
            $this->assertSame('run1@example.com', $db->fetch_assoc($query)['email'] ?? null);

            $query = $db->query("SELECT email FROM contacts WHERE email = 'run2@example.com'");
            $this->assertFalse($db->fetch_assoc($query));

            $this->assertArrayNotHasKey('contactcsvimport_run1', $_SESSION);
            $this->assertArrayHasKey('contactcsvimport_run2', $_SESSION);
            $this->assertSame([$file2], $_SESSION['contactcsvimport_run2']['files']);
        } finally {
            unset($_SESSION['contactcsvimport_run1'], $_SESSION['contactcsvimport_run2']);
        }
    }

    /**
     * Test that the CSV mapping form carries the import id and uses its state
     */
    public function test_import_map_form_uses_run_import_id()
    {
        $this->initOutput(\rcmail_action::MODE_HTTP, 'contacts', 'import');

        $_SESSION['contactcsvimport_run1'] = [
            'files' => [],
            'params' => ['replace' => false, 'target' => '0', 'with_groups' => 0],
            'map' => ['source' => ['run1_column'], 'destination' => ['name']],
        ];
        $_SESSION['contactcsvimport_run2'] = [
            'files' => [],
            'params' => ['replace' => false, 'target' => '0', 'with_groups' => 0],
            'map' => ['source' => ['run2_column'], 'destination' => ['name']],
        ];

        $property = new \ReflectionProperty(\rcmail_action_contacts_import::class, 'import_id');

        try {
            $property->setValue(null, 'run1');

            $result = \rcmail_action_contacts_import::import_map([
                'table-header-class' => null,
                'table-col-source-class' => null,
                'table-col-destination-class' => null,
            ]);

            $this->assertStringContainsString('name="_importid"', $result);
            $this->assertStringContainsString('value="run1"', $result);
            $this->assertStringContainsString('run1_column', $result);
            $this->assertStringNotContainsString('run2_column', $result);
        } finally {
            $property->setValue(null, null);
            unset($_SESSION['contactcsvimport_run1'], $_SESSION['contactcsvimport_run2']);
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
