<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\TestCase;

use function Roundcube\Tests\invokeMethod;

/**
 * Test class to test rcube_tnef_decoder class
 */
class TnefDecoderTest extends TestCase
{
    /**
     * Test TNEF decoding
     */
    public function test_decompress()
    {
        $body = file_get_contents(TESTS_DIR . 'src/one-file.tnef');
        $tnef = new \rcube_tnef_decoder();
        $result = $tnef->decompress($body);

        $this->assertSame('one-file', trim($result['message']['name']));
        $this->assertCount(1, $result['attachments']);
        $this->assertSame('application', $result['attachments'][0]['type']);
        $this->assertSame('octet-stream', $result['attachments'][0]['subtype']);
        $this->assertSame('AUTHORS', $result['attachments'][0]['name']);
        $this->assertSame(244, $result['attachments'][0]['size']);
        $this->assertMatchesRegularExpression('/Mark Simpson/', $result['attachments'][0]['stream']);
    }

    /**
     * Test TNEF decoding (#10193)
     */
    public function test_decompress_10193()
    {
        $body = file_get_contents(TESTS_DIR . 'src/winmail-10193.tnef');
        $tnef = new \rcube_tnef_decoder();
        $result = $tnef->decompress($body);

        $this->assertSame("..Re: Vyzva_Teplotka_Ordinace_perioperacni_pece\0.html", trim($result['message']['name']));
        $this->assertSame('text', $result['message']['type']);
        $this->assertSame('html', $result['message']['subtype']);
        $this->assertSame(16664, $result['message']['size']);
        $this->assertSame(16664, strlen($result['message']['stream']));
        $this->assertCount(3, $result['attachments']);
        $this->assertSame(34965, $result['attachments'][0]['size']);
        $this->assertSame(34965, strlen($result['attachments'][0]['stream']));
        $this->assertTrue(str_starts_with($result['attachments'][0]['stream'], "\x89PNG"));
        $this->assertSame('73471187-19a4-4a80-ac0b-6e776ff823fc', $result['attachments'][0]['content-id']);
        $this->assertSame(39201, $result['attachments'][1]['size']);
        $this->assertSame(39201, strlen($result['attachments'][1]['stream']));
        $this->assertTrue(str_starts_with($result['attachments'][1]['stream'], "\x89PNG"));
        $this->assertSame('32c2ea33-0a82-4941-9843-9b5bbd7e9cb2', $result['attachments'][1]['content-id']);
        $this->assertSame(37205, $result['attachments'][2]['size']);
        $this->assertSame(37205, strlen($result['attachments'][2]['stream']));
        $this->assertTrue(str_starts_with($result['attachments'][2]['stream'], "\x89PNG"));
        $this->assertSame('2be4b893-2b78-4442-81c0-8ddac66487c5', $result['attachments'][2]['content-id']);
    }

    /**
     * Test TNEF decoding
     */
    public function test_decompress_body()
    {
        $body = file_get_contents(TESTS_DIR . 'src/body.tnef');
        $tnef = new \rcube_tnef_decoder();
        $result = $tnef->decompress($body);

        $this->assertSame('Untitled.html', trim($result['message']['name']));
        $this->assertCount(0, $result['attachments']);
        $this->assertSame('text', $result['message']['type']);
        $this->assertSame('html', $result['message']['subtype']);
        $this->assertSame(5360, $result['message']['size']);
        $this->assertMatchesRegularExpression('/^<\!DOCTYPE HTML/', $result['message']['stream']);

        $tnef = new \rcube_tnef_decoder();
        $result = $tnef->decompress($body, true);

        $this->assertCount(0, $result['attachments']);
        $this->assertSame(5360, strlen($result['message']));
        $this->assertMatchesRegularExpression('/^<\!DOCTYPE HTML/', $result['message']);
    }

    /**
     * Test that a truncated compressed-RTF payload does not cause
     * out-of-bounds string reads (PHP warnings) in _decompressRTF().
     */
    public function test_decompressRTF_truncated()
    {
        $tnef = new \rcube_tnef_decoder();

        // First byte is a flags byte with bit 0 set, so the back-reference
        // branch is taken. The branch needs two more bytes (offset + length),
        // but the payload is truncated right after the flags byte. On
        // unmodified code this triggers "Uninitialized string offset" warnings.
        $truncated = [
            "\x01",           // flags byte only, no data follows
            "\x01\x00",       // flags + offset, length byte missing
            "\x00\x00",       // literal branch, then out of data mid-loop
        ];

        // Turn PHP warnings/notices into exceptions so we can assert cleanly.
        set_error_handler(static function ($errno, $errstr) {
            throw new \ErrorException($errstr, 0, $errno);
        });

        try {
            foreach ($truncated as $data) {
                // A large $size forces the loop to keep consuming input.
                $result = invokeMethod($tnef, '_decompressRTF', [$data, 1000]);
                $this->assertIsString($result);
            }
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Test decoding an attachment with malformed mimetype
     */
    public function test_decompress_mimetype()
    {
        $body = base64_decode('eJ8+IgEAAQaQCAAEAAAAAAABAAEAAgKQBgAAAAAAAAACBZAGAHwAAAADAAAAHgAHNwEAAAAHAAAA'
            . 'cG9jLmRhdAAeAA43AQAAADcAAABpbWFnZSZfcGFydD0zJl9ub2NoZWNrPTEmX2Rvd25sb2FkPTEj'
            . 'cHJvYmUvb2N0ZXQtc3RyZWFtAB4AEjcBAAAAFAAAAHJjLXBvYy1jaWQtMDAwMDAwMDAxsB0CD4AG'
            . 'AAsAAABwbGFjZWhvbGRlcoME');

        $tnef = new \rcube_tnef_decoder();
        $result = $tnef->decompress($body);

        $this->assertSame('application', $result['attachments'][0]['type']);
        $this->assertSame('octet-stream', $result['attachments'][0]['subtype']);
    }

    /**
     * Test decoding with uncapped MAPI bool/int attribute value
     */
    public function test_decompress_uncapped_bool_or_int()
    {
        $tnef = new \rcube_tnef_decoder();
        $result = [];

        // VULNERABLE: MAPI_INT with MAPI_MV_FLAG set, num_mval=20M, buffer depleted
        $payload = pack('V', 1)
            . pack('v', 0x1003)
            . pack('v', 0x0037)
            . pack('V', 20000000);

        $t = microtime(true);
        invokeMethod($tnef, '_extractMapiAttributes', [$payload, &$result]);
        $this->assertTrue(microtime(true) - $t < 1);
    }

    /**
     * Test decoding TNEF data embedded in an attachment (#10523)
     */
    public function test_decompress_nested()
    {
        $tnef = new \rcube_tnef_decoder();

        $result = $tnef->decompress($this->nested_tnef(1, 'Nested message'));
        $this->assertSame('Nested message', $result['message']['name']);

        // TNEF data embedded in an embedded attachment is not followed
        $result = $tnef->decompress($this->nested_tnef(2, 'Nested message'));
        $this->assertArrayNotHasKey('name', $result['message']);

        $result = $tnef->decompress($this->nested_tnef(1000, 'Nested message'));
        $this->assertArrayNotHasKey('name', $result['message']);
    }

    /**
     * Test that attributes with no value, or cut off, cause no PHP warnings (#10520)
     */
    public function test_decompress_missing_values()
    {
        $header = pack('V', \rcube_tnef_decoder::SIGNATURE) . pack('v', 1)
            . pack('C', 1) . pack('V', 0) . pack('V', 0) . pack('v', 0);
        $attachment = $header . pack('C', \rcube_tnef_decoder::LVL_ATTACHMENT)
            . pack('V', \rcube_tnef_decoder::ARENDDATA) . pack('V', 0) . pack('v', 0);

        $data = [
            // Message codepage: no value, and two bytes of four
            $header . pack('C', \rcube_tnef_decoder::LVL_MESSAGE) . pack('V', \rcube_tnef_decoder::AOEMCODEPAGE) . pack('V', 0),
            $header . pack('C', \rcube_tnef_decoder::LVL_MESSAGE) . pack('V', \rcube_tnef_decoder::AOEMCODEPAGE) . pack('V', 4) . "\xE4\x04",
            // Attachment name: cut off after the size
            $attachment . pack('C', \rcube_tnef_decoder::LVL_ATTACHMENT) . pack('V', \rcube_tnef_decoder::AFILENAME) . pack('V', 8),
        ];

        // MAPI attributes: a list of no values, and one value cut off after its size
        $names = [
            \rcube_tnef_decoder::MAPI_RTF_COMPRESSED,
            \rcube_tnef_decoder::MAPI_BODY,
            \rcube_tnef_decoder::MAPI_BODY_HTML,
            \rcube_tnef_decoder::MAPI_ATTACH_LONG_FILENAME,
            \rcube_tnef_decoder::MAPI_ATTACH_MIME_TAG,
            \rcube_tnef_decoder::MAPI_ATTACH_CONTENT_ID,
            \rcube_tnef_decoder::MAPI_ATTACH_DATA,
        ];

        foreach ($names as $name) {
            foreach ([\rcube_tnef_decoder::MAPI_STRING, \rcube_tnef_decoder::MAPI_UNICODE_STRING] as $type) {
                foreach ([pack('V', 0), pack('V', 1) . pack('V', 8)] as $value) {
                    $props = pack('V', 1) . pack('v', $type) . pack('v', $name) . $value;
                    $data[] = $header . pack('C', \rcube_tnef_decoder::LVL_MESSAGE)
                        . pack('V', \rcube_tnef_decoder::AMAPIPROPS) . pack('V', strlen($props)) . $props . pack('v', 0);
                }
            }
        }

        // Turn PHP warnings/notices into exceptions so we can assert cleanly.
        set_error_handler(static function ($errno, $errstr) {
            throw new \ErrorException($errstr, 0, $errno);
        });

        try {
            foreach ($data as $input) {
                $result = (new \rcube_tnef_decoder())->decompress($input);
                $this->assertIsArray($result['message']);
            }

            $result = (new \rcube_tnef_decoder())->decompress($data[2]);
            $this->assertCount(1, $result['attachments']);
            $this->assertSame('', $result['attachments'][0]['name']);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Test rtf2text()
     */
    public function test_rtf2text()
    {
        $body = file_get_contents(TESTS_DIR . 'src/sample.rtf');
        $text = \rcube_tnef_decoder::rtf2text($body);

        $this->assertMatchesRegularExpression('/^[a-zA-Z1-6!&<,> \n\r\.]+$/', $text);
        $this->assertTrue(str_contains($text, 'Alex Skolnick'));
        $this->assertTrue(str_contains($text, 'Heading 1'));
        $this->assertTrue(str_contains($text, 'Heading 2'));
        $this->assertTrue(str_contains($text, 'Heading 3'));
        $this->assertTrue(str_contains($text, 'Heading 4'));
        $this->assertTrue(str_contains($text, 'Heading 5'));
        $this->assertTrue(str_contains($text, 'Heading 6'));
        $this->assertTrue(str_contains($text, 'This is the first normal paragraph!'));
        $this->assertTrue(str_contains($text, 'This is a chunk of normal text.'));
        $this->assertTrue(str_contains($text, 'This is a chunk of normal text with specials, &, <, and >.'));
        $this->assertTrue(str_contains($text, 'This is a second paragraph.'));
        $this->assertTrue(str_contains($text, 'This is text with embedded  bold,  italic, and  underline styles.'));
        $this->assertTrue(str_contains($text, 'Here is the  anchor style. And here is the  Image style.'));
    }

    /**
     * Build TNEF data with a subject, embedded $depth times in MAPI attachment data
     */
    private function nested_tnef(int $depth, string $subject): string
    {
        $header = pack('V', \rcube_tnef_decoder::SIGNATURE) . pack('v', 1)
            . pack('C', 1) . pack('V', 0) . pack('V', 0) . pack('v', 0);

        $data = $header . pack('C', \rcube_tnef_decoder::LVL_MESSAGE)
            . pack('V', \rcube_tnef_decoder::ASUBJECT) . pack('V', strlen($subject)) . $subject . pack('v', 0);

        for ($i = 0; $i < $depth; $i++) {
            // One binary MAPI_ATTACH_DATA attribute: a 16-byte GUID and the embedded TNEF data
            $value = str_repeat("\0", 16) . $data;
            $props = pack('V', 1)
                . pack('v', \rcube_tnef_decoder::MAPI_BINARY) . pack('v', \rcube_tnef_decoder::MAPI_ATTACH_DATA)
                . pack('V', 1) . pack('V', strlen($value)) . $value . str_repeat("\0", (4 - strlen($value) % 4) % 4);

            $data = $header . pack('C', \rcube_tnef_decoder::LVL_MESSAGE)
                . pack('V', \rcube_tnef_decoder::AMAPIPROPS) . pack('V', strlen($props)) . $props . pack('v', 0);
        }

        return $data;
    }
}
