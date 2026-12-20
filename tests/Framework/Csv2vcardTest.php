<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_csv2vcard class
 */
class Csv2vcardTest extends TestCase
{
    public function test_import_generic()
    {
        $csv = new \rcube_csv2vcard();

        // empty input
        $csv->import('');
        $this->assertSame([], $csv->export());
    }

    public function test_localization_files()
    {
        foreach (glob(RCUBE_LOCALIZATION_DIR . '*/csv2vcard.inc') as $filename) {
            $map = null;
            require $filename;
            $this->assertTrue(count($map) > 0);
        }
    }

    public function test_import_leading_blank_lines()
    {
        $csv = new \rcube_csv2vcard();
        $input = "\xEF\xBB\xBF\r\n\r\n \t\r\nPrimary Email\r\ntest@example.org\r\n";

        $mapping = $csv->import($input, true);
        $this->assertSame(['Primary Email'], $mapping['source']);
        $this->assertSame(['email:home'], $mapping['destination']);

        $csv->import($input);
        $this->assertCount(1, $csv->export());
    }

    public function test_import_tb_plain()
    {
        $csv_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/tb_plain.csv');
        $vcf_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/tb_plain.vcf');

        $csv = new \rcube_csv2vcard();
        $csv->import($csv_text);
        $result = $csv->export();

        $this->assertCount(1, $result);

        $vcard = $result[0]->export(false);
        $vcf_text = trim(str_replace("\r\n", "\n", $vcf_text));
        $vcard = trim(str_replace("\r\n", "\n", $vcard));

        $this->assertSame($vcf_text, $vcard);
    }

    public function test_import_email()
    {
        $csv_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/email.csv');
        $vcf_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/email.vcf');

        $csv = new \rcube_csv2vcard();
        $csv->import($csv_text);
        $result = $csv->export();

        $this->assertCount(4, $result);

        $vcard = '';
        foreach ($result as $vcf) {
            $vcard .= $vcf->export(false) . "\n";
        }

        $vcf_text = trim(str_replace("\r\n", "\n", $vcf_text));
        $vcard = trim(str_replace("\r\n", "\n", $vcard));
        $this->assertSame($vcf_text, $vcard);
    }

    public function test_google_mapping_skips_blank_rows()
    {
        $csv = new \rcube_csv2vcard();
        $input = "First Name,E-mail 1 - Label,E-mail 1 - Value\r\n"
            . " \t\r\n,,\r\n\"\",\"\",\"\"\r\nAda,Work,ada@example.org";
        $map = $csv->import($input, true);

        $this->assertSame('email:work', $map['destination'][2] ?? null);
        $csv->import($input);
        $this->assertCount(1, $csv->export());
    }

    public function test_google_mapping_with_missing_label_column()
    {
        $csv = new \rcube_csv2vcard();
        $input = "First Name,E-mail 1 - Value,E-mail 1 - Label\nAda,ada@example.org";
        $map = $csv->import($input, true);

        $this->assertSame('email:other', $map['destination'][1]);
    }

    public function test_google_import_with_missing_trailing_values()
    {
        $csv = new \rcube_csv2vcard();
        $input = "First Name,E-mail 1 - Label,E-mail 1 - Value\n"
            . "Ada,Work,ada@example.org\nBen\nCam,Work,cam@example.org";
        $csv->import($input);
        $cards = $csv->export();

        $this->assertCount(3, $cards);
        $this->assertStringContainsString('Ben', $cards[1]->export(false));
        $this->assertStringNotContainsString('EMAIL', $cards[1]->export(false));
        $this->assertStringContainsString('cam@example.org', $cards[2]->export(false));
    }

    public function test_import_gmail()
    {
        $csv_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/gmail.csv');
        $vcf_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/gmail.vcf');

        $csv = new \rcube_csv2vcard();
        $csv->import($csv_text);
        $result = $csv->export();

        $this->assertCount(1, $result);

        $vcard = $result[0]->export(false);
        $vcf_text = trim(str_replace("\r\n", "\n", $vcf_text));
        $vcard = trim(str_replace("\r\n", "\n", $vcard));

        $this->assertSame($vcf_text, $vcard);
    }

    public function test_import_google()
    {
        $csv_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/google.csv');
        $vcf_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/google.vcf');

        $csv = new \rcube_csv2vcard();
        $csv->import($csv_text);
        $result = $csv->export();

        $this->assertCount(1, $result);

        $vcard = $result[0]->export(false);
        $vcf_text = trim(str_replace("\r\n", "\n", $vcf_text));
        $vcard = trim(str_replace("\r\n", "\n", $vcard));

        $this->assertSame($vcf_text, $vcard);
    }

    public function test_import_outlook()
    {
        $csv_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/outlook.csv');
        $vcf_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/outlook.vcf');

        $csv = new \rcube_csv2vcard();
        $csv->import($csv_text);
        $result = $csv->export();

        $this->assertCount(1, $result);

        $vcard = $result[0]->export(false);
        $vcf_text = trim(str_replace("\r\n", "\n", $vcf_text));
        $vcard = trim(str_replace("\r\n", "\n", $vcard));

        $this->assertSame($vcf_text, $vcard);
    }

    public function test_import_all()
    {
        $csv_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/all.csv');
        $vcf_text = file_get_contents(TESTS_DIR . '/src/Csv2vcard/all.vcf');

        $csv = new \rcube_csv2vcard();
        $csv->import($csv_text);
        $result = $csv->export();

        $this->assertCount(1, $result);

        $vcard = $result[0]->export(false);
        $vcf_text = trim(str_replace("\r\n", "\n", $vcf_text));
        $vcard = trim(str_replace("\r\n", "\n", $vcard));

        $this->assertSame($vcf_text, $vcard);
    }
}
