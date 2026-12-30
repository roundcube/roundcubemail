<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_mime class
 */
class MimeTest extends TestCase
{
    /**
     * Test decoding of single e-mail address strings
     * Uses rcube_mime::decode_address_list()
     */
    public function test_decode_single_address()
    {
        $headers = [
            0 => 'test@domain.tld',
            1 => '<test@domain.tld>',
            2 => 'Test <test@domain.tld>',
            3 => 'Test Test <test@domain.tld>',
            4 => 'Test Test<test@domain.tld>',
            5 => '"Test Test" <test@domain.tld>',
            6 => '"Test Test"<test@domain.tld>',
            7 => '"Test \" Test" <test@domain.tld>',
            8 => '"Test<Test" <test@domain.tld>',
            9 => '=?ISO-8859-1?B?VGVzdAo=?= <test@domain.tld>',
            10 => '=?ISO-8859-1?B?VGVzdAo=?=<test@domain.tld>', // #1487068
            // comments in address (#1487673)
            11 => 'Test (comment) <test@domain.tld>',
            12 => '"Test" (comment) <test@domain.tld>',
            13 => '"Test (comment)" (comment) <test@domain.tld>',
            14 => '(comment) <test@domain.tld>',
            15 => 'Test <test@(comment)domain.tld>',
            16 => 'Test Test ((comment)) <test@domain.tld>',
            17 => 'test@domain.tld (comment)',
            18 => '"Test,Test" <test@domain.tld>',
            // 1487939
            19 => 'Test <"test test"@domain.tld>',
            20 => '<"test test"@domain.tld>',
            21 => '"test test"@domain.tld',
            // invalid (#1489092)
            22 => '"John Doe @ SomeBusinessName" <MAILER-DAEMON>',
            23 => '=?UTF-8?B?IlRlc3QsVGVzdCI=?= <test@domain.tld>',
            // invalid, but we do our best to parse correctly
            24 => '"email@test.com" <>',
            // valid with redundant quoting (#1490040)
            25 => '"user"@"domain.tld"',
            // invalid addr-spec (#8164)
            26 => '"Test.org"<test@domain.tld',
            27 => '<test@domain.tld',
            // encoded-word with separators inside it (comma, colon, semicolon)
            28 => '=?utf-8?Q?Doe,_John?= <test@domain.tld>',
            29 => '=?utf-8?Q?Re:_John?= <test@domain.tld>',
            30 => '=?utf-8?Q?Doe;John?= <test@domain.tld>',
        ];

        $results = [
            0 => [1, '', 'test@domain.tld'],
            1 => [1, '', 'test@domain.tld'],
            2 => [1, 'Test', 'test@domain.tld'],
            3 => [1, 'Test Test', 'test@domain.tld'],
            4 => [1, 'Test Test', 'test@domain.tld'],
            5 => [1, 'Test Test', 'test@domain.tld'],
            6 => [1, 'Test Test', 'test@domain.tld'],
            7 => [1, 'Test " Test', 'test@domain.tld'],
            8 => [1, 'Test<Test', 'test@domain.tld'],
            9 => [1, 'Test', 'test@domain.tld'],
            10 => [1, 'Test', 'test@domain.tld'],
            11 => [1, 'Test', 'test@domain.tld'],
            12 => [1, 'Test', 'test@domain.tld'],
            13 => [1, 'Test (comment)', 'test@domain.tld'],
            14 => [1, '', 'test@domain.tld'],
            15 => [1, 'Test', 'test@domain.tld'],
            16 => [1, 'Test Test', 'test@domain.tld'],
            17 => [1, '', 'test@domain.tld'],
            18 => [1, 'Test,Test', 'test@domain.tld'],
            19 => [1, 'Test', '"test test"@domain.tld'],
            20 => [1, '', '"test test"@domain.tld'],
            21 => [1, '', '"test test"@domain.tld'],
            // invalid (#1489092)
            22 => [1, 'John Doe @ SomeBusinessName', 'MAILER-DAEMON'],
            23 => [1, 'Test,Test', 'test@domain.tld'],
            24 => [1, '', 'email@test.com'],
            25 => [1, '', 'user@domain.tld'],
            26 => [1, 'Test.org', 'test@domain.tld'],
            27 => [1, '', 'test@domain.tld'],
            28 => [1, 'Doe, John', 'test@domain.tld'],
            29 => [1, 'Re: John', 'test@domain.tld'],
            30 => [1, 'Doe;John', 'test@domain.tld'],
        ];

        foreach ($headers as $idx => $header) {
            $res = \rcube_mime::decode_address_list($header);

            $this->assertSame($results[$idx][0], count($res), 'Rows number in result for header: ' . $header);
            $this->assertSame($results[$idx][1], $res[1]['name'], 'Name part decoding for header: ' . $header);
            $this->assertSame($results[$idx][2], $res[1]['mailto'], 'Email part decoding for header: ' . $header);
        }
    }

    /**
     * Test decoding of address groups
     * Uses rcube_mime::decode_address_list()
     */
    public function test_decode_address_groups()
    {
        $headers = [
            0 => 'undisclosed-recipients:;',
            1 => 'group:test1@email.com',
            2 => 'group:<test1@email.com>',
            3 => 'group:test1@email.com,test2@email.com',
            4 => 'group: <test1@email.com>,<test2@email.com>',
            5 => '"test:group": "TEST1" <test1@email.com>,"TEST2" <test2@email.com>; test3@email.com',
            6 => '<test3@email.com>, testgroup: "TEST1" <test1@email.com>, "TEST2" <test2@email.com>;',
            7 => '<test3@email.com>, testgroup: "TEST1" <test1@email.com>, "TEST2" <test2@email.com>',
            8 => 'test3@email.com, testgroup: "TEST1" <test1@email.com>, "TEST2" <test2@email.com>',
            9 => 'Test <attacker@example.org>:<admin@example.net>',
            10 => '"Test Foo:" <attacker@example.org>:<admin@example.net>',
            11 => '<attacker@example.org>:<admin@example.net>',
            12 => 'attacker@example.org:<admin@example.net>',
        ];

        $results = [
            0 => [],
            1 => [1 => ['name' => 'group', 'mailto' => 'test1@email.com', 'string' => 'group <test1@email.com>']],
            2 => [1 => ['name' => 'group', 'mailto' => 'test1@email.com', 'string' => 'group <test1@email.com>']],
            3 => [
                1 => ['name' => 'group', 'mailto' => 'test1@email.com', 'string' => 'group <test1@email.com>'],
                2 => ['name' => '', 'mailto' => 'test2@email.com', 'string' => 'test2@email.com'],
            ],
            4 => [
                1 => ['name' => 'group', 'mailto' => 'test1@email.com', 'string' => 'group <test1@email.com>'],
                2 => ['name' => '', 'mailto' => 'test2@email.com', 'string' => 'test2@email.com'],
            ],
            5 => [
                1 => ['name' => 'test:group TEST1', 'mailto' => 'test1@email.com', 'string' => '"test:group TEST1" <test1@email.com>'],
                2 => ['name' => 'TEST2', 'mailto' => 'test2@email.com', 'string' => 'TEST2 <test2@email.com>'],
                3 => ['name' => '', 'mailto' => 'test3@email.com', 'string' => 'test3@email.com'],
            ],
            6 => [
                1 => ['name' => '', 'mailto' => 'test3@email.com', 'string' => 'test3@email.com'],
                2 => ['name' => 'testgroup TEST1', 'mailto' => 'test1@email.com', 'string' => 'testgroup TEST1 <test1@email.com>'],
                3 => ['name' => 'TEST2', 'mailto' => 'test2@email.com', 'string' => 'TEST2 <test2@email.com>'],
            ],
            7 => [
                1 => ['name' => '', 'mailto' => 'test3@email.com', 'string' => 'test3@email.com'],
                2 => ['name' => 'testgroup TEST1', 'mailto' => 'test1@email.com', 'string' => 'testgroup TEST1 <test1@email.com>'],
                3 => ['name' => 'TEST2', 'mailto' => 'test2@email.com', 'string' => 'TEST2 <test2@email.com>'],
            ],
            8 => [
                1 => ['name' => '', 'mailto' => 'test3@email.com', 'string' => 'test3@email.com'],
                2 => ['name' => 'testgroup TEST1', 'mailto' => 'test1@email.com', 'string' => 'testgroup TEST1 <test1@email.com>'],
                3 => ['name' => 'TEST2', 'mailto' => 'test2@email.com', 'string' => 'TEST2 <test2@email.com>'],
            ],
            9 => [
                1 => ['name' => 'Test <attacker@example.org>', 'mailto' => 'admin@example.net', 'string' => '"Test <attacker@example.org>" <admin@example.net>'],
            ],
            10 => [
                1 => ['name' => '"Test Foo:" <attacker@example.org>', 'mailto' => 'admin@example.net', 'string' => '"\"Test Foo:\" <attacker@example.org>" <admin@example.net>'],
            ],
            11 => [
                1 => ['name' => '<attacker@example.org>', 'mailto' => 'admin@example.net', 'string' => '"<attacker@example.org>" <admin@example.net>'],
            ],
            12 => [
                1 => ['name' => 'attacker@example.org', 'mailto' => 'admin@example.net', 'string' => '"attacker@example.org" <admin@example.net>'],
            ],
        ];

        // Note: For now we expect group names ignored, and members handled as independent addresses

        foreach ($headers as $idx => $header) {
            $res = \rcube_mime::decode_address_list($header);

            $this->assertSame($results[$idx], $res, "Decode address groups (#{$idx})");
        }
    }

    /**
     * Test that special characters in a name are preserved
     * Uses rcube_mime::decode_address_list()
     */
    public function test_decode_address_list_special_chars()
    {
        foreach (['DOMAIN\test', 'Test\\', 'Test\"', 'Test "quoted"', 'Test, Test'] as $name) {
            $input = format_email_recipient('test@domain.tld', $name);
            $result = \rcube_mime::decode_address_list("{$input}, test2@domain.tld");

            $this->assertCount(2, $result);
            $this->assertSame(['name' => $name, 'mailto' => 'test@domain.tld', 'string' => $input], $result[1]);
        }
    }

    /**
     * Test sanitization of decoded header values
     * Uses rcube_mime::decode_address_list()
     */
    public function test_decode_address_list_sanitization()
    {
        $content = "Attacker\r\nX-Injected-By: test\r\nX-Pad: p";
        $input = '=?UTF-8?B?' . base64_encode($content) . '?= <victim@example.com>';
        $result = \rcube_mime::decode_address_list($input);

        $content = str_replace("\r\n", ' ', $content);
        $this->assertSame($content, $result[1]['name']);
        $this->assertSame("\"{$content}\" <victim@example.com>", $result[1]['string']);
    }

    /**
     * Test decoding of header values
     * Uses rcube_mime::decode_mime_string()
     */
    public function test_header_decode_qp()
    {
        $test = [
            // #1488232: invalid character "?"
            'quoted-printable (1)' => [
                'in' => '=?utf-8?Q?Certifica=C3=A7=C3=A3??=',
                'out' => 'Certifica=C3=A7=C3=A3?',
            ],
            'quoted-printable (2)' => [
                'in' => '=?utf-8?Q?Certifica=?= =?utf-8?Q?C3=A7=C3=A3?=',
                'out' => 'Certifica=C3=A7=C3=A3',
            ],
            'quoted-printable (3)' => [
                'in' => '=?utf-8?Q??= =?utf-8?Q??=',
                'out' => '',
            ],
            'quoted-printable (4)' => [
                'in' => '=?utf-8?Q??= a =?utf-8?Q??=',
                'out' => ' a ',
            ],
            'quoted-printable (5)' => [
                'in' => '=?utf-8?Q?a?= =?utf-8?Q?b?=',
                'out' => 'ab',
            ],
            'quoted-printable (6)' => [
                'in' => '=?utf-8?Q?   ?= =?utf-8?Q?a?=',
                'out' => '   a',
            ],
            'quoted-printable (7)' => [
                'in' => '=?utf-8?Q?___?= =?utf-8?Q?a?=',
                'out' => '   a',
            ],
        ];

        foreach ($test as $idx => $item) {
            $res = \rcube_mime::decode_mime_string($item['in'], 'UTF-8');
            $res = quoted_printable_encode($res);

            $this->assertSame($item['out'], $res, 'Header decoding for: ' . $idx);
        }
    }

    /**
     * Test decoding of raw UTF-8 headers (RFC 6532)
     * Uses rcube_mime::decode_mime_string()
     */
    public function test_header_decode_raw_utf8()
    {
        // Raw UTF-8 Korean with wrong fallback charset - should be preserved
        $korean = "\xEC\x95\x88\xEB\x85\x95\xED\x95\x98\xEC\x84\xB8\xEC\x9A\x94"; // 안녕하세요
        $res = \rcube_mime::decode_mime_string($korean, 'ISO-8859-1');
        $this->assertSame($korean, $res, 'Raw UTF-8 header with Latin-1 fallback');

        // Latin-1 high bytes (not valid UTF-8) - should still be converted
        $latin1 = "caf\xE9"; // café in ISO-8859-1
        $res = \rcube_mime::decode_mime_string($latin1, 'ISO-8859-1');
        $this->assertSame('café', $res, 'Latin-1 header should be converted');
    }

    /**
     * Test headers parsing
     */
    public function test_parse_headers()
    {
        $this->assertSame([], \rcube_mime::parse_headers(null));
        $this->assertSame([], \rcube_mime::parse_headers(''));

        $headers = "Subject: Test\r\n"
            . "To: test@test1.com\r\n\ttest@test2.com\r\n";

        $expected = [
            'subject' => 'Test',
            'to' => 'test@test1.com test@test2.com',
        ];

        $this->assertSame($expected, \rcube_mime::parse_headers($headers));
    }

    /**
     * Test rcube_mime::explode_header_string()
     */
    public function test_explode_header_string()
    {
        $this->assertSame(['"a,b"', ' c'], \rcube_mime::explode_header_string(',', '"a,b", c'));
        $this->assertSame(['"a\",b"', ' c'], \rcube_mime::explode_header_string(',', '"a\",b", c'));
        $this->assertSame(['a ', ' b'], \rcube_mime::explode_header_string(',', 'a (x,\)y), b', true));

        // Unterminated quoted string ending with a backslash (#10503)
        $this->assertSame(['"a\\'], \rcube_mime::explode_header_string(',', '"a\\'));
    }

    /**
     * Test format=flowed unfolding
     */
    public function test_format_flowed()
    {
        $raw = file_get_contents(TESTS_DIR . 'src/format-flowed-unfolded.txt');
        $flowed = file_get_contents(TESTS_DIR . 'src/format-flowed.txt');

        $this->assertSame($flowed, \rcube_mime::format_flowed($raw, 80), 'Test correct folding and space-stuffing');
    }

    /**
     * Test format=flowed unfolding
     */
    public function test_unfold_flowed()
    {
        $flowed = file_get_contents(TESTS_DIR . 'src/format-flowed.txt');
        $unfolded = file_get_contents(TESTS_DIR . 'src/format-flowed-unfolded.txt');

        $this->assertSame($unfolded, \rcube_mime::unfold_flowed($flowed), 'Test correct unfolding of quoted lines');
    }

    /**
     * Test format=flowed unfolding (#1490284)
     */
    public function test_unfold_flowed2()
    {
        $flowed = "> culpa qui officia deserunt mollit anim id est laborum.\r\n"
                    . "> \r\n"
                    . "Sed ut perspiciatis unde omnis iste natus error \r\nsit voluptatem";
        $unfolded = "> culpa qui officia deserunt mollit anim id est laborum.\r\n"
                    . "> \r\n"
                    . 'Sed ut perspiciatis unde omnis iste natus error sit voluptatem';

        $this->assertSame($unfolded, \rcube_mime::unfold_flowed($flowed), 'Test correct unfolding of quoted lines [2]');
    }

    /**
     * Test format=flowed delsp=yes unfolding (RFC3676)
     */
    public function test_unfold_flowed_delsp()
    {
        $flowed = "そしてジョバンニはすぐうしろの天気輪の柱が \r\n"
                    . "いつかぼんやりした三角標の形になって、しば \r\n"
                    . "らく蛍のように、ぺかぺか消えたりともったり \r\n"
                    . 'しているのを見ました。';
        $unfolded = 'そしてジョバンニはすぐうしろの天気輪の柱がいつかぼんやりした三角標の形になって、しばらく蛍のように、ぺかぺか消えたりともったりしているのを見ました。';

        $this->assertSame($unfolded, \rcube_mime::unfold_flowed($flowed, null, true), 'Test correct unfolding of flowed DelSp=Yes lines');
    }

    /**
     * Test wordwrap()
     */
    public function test_wordwrap()
    {
        $samples = [
            [
                ["aaaa aaaa\n           aaaa"],
                "aaaa aaaa\n           aaaa",
            ],
            [
                ['123456789 123456789 123456789 123', 29],
                "123456789 123456789 123456789\n123",
            ],
            [
                ['123456789   3456789 123456789', 29],
                '123456789   3456789 123456789',
            ],
            [
                ['123456789 123456789 123456789   123', 29],
                "123456789 123456789 123456789\n  123",
            ],
            [
                ['abc', 1, "\n", true],
                "a\nb\nc",
            ],
            [
                ['ąść', 1, "\n", true, 'UTF-8'],
                "ą\nś\nć",
            ],
            [
                [">abc\n>def", 2, "\n", true],
                ">abc\n>def",
            ],
            [
                ['abc def', 3, '-'],
                'abc-def',
            ],
            [
                ["----------------------------------------------------------------------------------------\nabc                        def123456789012345", 76],
                "----------------------------------------------------------------------------------------\nabc                        def123456789012345",
            ],
            [
                ["-------\nabc def", 5],
                "-------\nabc\ndef",
            ],
            [
                ['http://xx.xxx.xx.xxx:8080/addressbooks/roundcubexxxxx%40xxxxxxxxxxxxxxxxxxxxxxx.xx.xx/testing/', 70],
                'http://xx.xxx.xx.xxx:8080/addressbooks/roundcubexxxxx%40xxxxxxxxxxxxxxxxxxxxxxx.xx.xx/testing/',
            ],
            [
                ['this-is-just-some-blabla-to-make-this-more-than-seventy-five-characters-in-a-row -- this line should be wrapped', 20, "\n"],
                "this-is-just-some-blabla-to-make-this-more-than-seventy-five-characters-in-a-row\n-- this line should\nbe wrapped",
            ],
            [
                [\rcube_charset::convert('㈱山﨑工業', 'UTF-8', 'ISO-2022-JP'), 1, "\n", true, 'ISO-2022-JP'],
                \rcube_charset::convert("㈱\n山\n﨑\n工\n業", 'UTF-8', 'ISO-2022-JP'),
            ],
        ];

        foreach ($samples as $sample) {
            $this->assertSame($sample[1], call_user_func_array(['rcube_mime', 'wordwrap'], $sample[0]), 'Test text wrapping');
        }
    }

    /**
     * Test parse_message()
     */
    public function test_parse_message()
    {
        $file = file_get_contents(__DIR__ . '/../src/html.msg');
        $result = \rcube_mime::parse_message($file);

        $this->assertInstanceOf(\rcube_message_part::class, $result);
        $this->assertSame('multipart/alternative', $result->mimetype);
        $this->assertSame('1.0', $result->headers['mime-version']);
        $this->assertSame('=_68eeaf4ab95b5312965e45c33362338e', $result->ctype_parameters['boundary']);
        $this->assertSame('1', $result->parts[0]->mime_id);
        $this->assertSame(12, $result->parts[0]->size);
        $this->assertSame('text/plain', $result->parts[0]->mimetype);
        $this->assertSame('this is test', $result->parts[0]->body);
        $this->assertSame('2', $result->parts[1]->mime_id);
        $this->assertSame(0, $result->parts[1]->size);
        $this->assertSame('multipart/related', $result->parts[1]->mimetype);
        $this->assertCount(2, $result->parts[1]->parts);
        $this->assertSame('2.1', $result->parts[1]->parts[0]->mime_id);
        $this->assertSame(257, $result->parts[1]->parts[0]->size);
        $this->assertSame('text/html', $result->parts[1]->parts[0]->mimetype);
        $this->assertSame('UTF-8', $result->parts[1]->parts[0]->charset);
        $this->assertMatchesRegularExpression('/<html>/', $result->parts[1]->parts[0]->body);
        $this->assertSame('2.2', $result->parts[1]->parts[1]->mime_id);
        $this->assertSame(793, $result->parts[1]->parts[1]->size);
        $this->assertSame('image/jpeg', $result->parts[1]->parts[1]->mimetype);
        $this->assertSame('base64', $result->parts[1]->parts[1]->encoding);
        $this->assertSame('inline', $result->parts[1]->parts[1]->disposition);
        $this->assertSame('photo-mini.jpg', $result->parts[1]->parts[1]->filename);
    }

    /**
     * Test is_smime_signed_data()
     */
    public function test_is_smime_signed_data()
    {
        $oid = "\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x07";

        // DER with a long and a short length, BER with indefinite length
        $this->assertTrue(\rcube_mime::is_smime_signed_data("\x30\x82\x06\x4D{$oid}\x02\xA0\x82"));
        $this->assertTrue(\rcube_mime::is_smime_signed_data("\x30\x7F{$oid}\x02\xA0\x7D"));
        $this->assertTrue(\rcube_mime::is_smime_signed_data("\x30\x80{$oid}\x02\xA0\x80"));

        // enveloped-data, data (not encapsulated), base64 text, too short
        $this->assertFalse(\rcube_mime::is_smime_signed_data("\x30\x82\x02\x0C{$oid}\x03\xA0\x82"));
        $this->assertFalse(\rcube_mime::is_smime_signed_data("\x30\x82\x02\x0C{$oid}\x01\xA0\x82"));
        $this->assertFalse(\rcube_mime::is_smime_signed_data('MIAGCSqGSIb3DQEHAqCAMIACAQExDTALBglghkgBZQMEAgEwgAYJ'));
        $this->assertFalse(\rcube_mime::is_smime_signed_data("\x30\x82\x06\x4D{$oid}"));
        $this->assertFalse(\rcube_mime::is_smime_signed_data(''));
        $this->assertFalse(\rcube_mime::is_smime_signed_data(false));
    }

    /**
     * Test smime_signed_content()
     */
    public function test_smime_signed_content()
    {
        $dir = TESTS_DIR . 'MessageRendering/data/greenmail/test-message-rendering@localhost/INBOX/';
        $data = static function ($file) use ($dir) {
            [, $body] = explode("\r\n\r\n", file_get_contents($dir . $file), 2);

            return base64_decode($body);
        };
        $temp_dir = \rcube::get_instance()->config->get('temp_dir');
        $temp_files = count(glob($temp_dir . '/' . RCUBE_TEMP_FILE_PREFIX . 'smime*'));

        // BER encoded (indefinite lengths)
        $content = \rcube_mime::smime_signed_content($data('smime-signed-data.eml'));
        $this->assertStringStartsWith("MIME-Version: 1.0\r\nContent-Type: multipart/mixed;\r\n", $content);
        $this->assertStringEndsWith("------=_NextPart_000_0001_01DD0001--\r\n", $content);

        // DER encoded
        $content = \rcube_mime::smime_signed_content($data('smime-signed-text.eml'));
        $this->assertSame("Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\nA signed plain text message.\r\n", $content);

        // encrypted, broken and other data
        $this->assertNull(\rcube_mime::smime_signed_content($data('smime-enveloped-data.eml')));
        $this->assertNull(\rcube_mime::smime_signed_content(substr($data('smime-signed-text.eml'), 0, 300)));
        $this->assertNull(\rcube_mime::smime_signed_content('test'));

        // no temp files and OpenSSL errors left
        $this->assertCount($temp_files, glob($temp_dir . '/' . RCUBE_TEMP_FILE_PREFIX . 'smime*'));
        $this->assertFalse(openssl_error_string());
    }

    /**
     * Test file_content_type()
     */
    public function test_file_content_type()
    {
        $file = INSTALL_PATH . 'program/resources/blocked.gif';

        // Test file path
        $this->assertSame('image/gif', \rcube_mime::file_content_type($file, 'blocked.gif'));
        $this->assertSame('image/gif', \rcube_mime::file_content_type($file, 'blocked.gif', 'application/octet-stream', false, false));

        // Test file content
        $content = file_get_contents($file);
        $this->assertSame('image/gif', \rcube_mime::file_content_type($content, 'blocked.gif', 'application/octet-stream', true, true));
        $this->assertSame('image/gif', \rcube_mime::file_content_type($content, 'blocked.gif', 'application/octet-stream', true, false));

        // Test pdf file
        $file = INSTALL_PATH . 'program/resources/dummy.pdf';
        $content = file_get_contents($file);
        $this->assertSame('application/pdf', \rcube_mime::file_content_type($content, '', 'application/octet-stream', true, true));
        $this->assertSame('application/pdf', \rcube_mime::file_content_type($file, '', 'application/octet-stream', false, true));

        // Test jpg file
        $file = TESTS_DIR . 'src/logo.jpg';
        $content = file_get_contents($file);
        $this->assertSame('image/jpeg', \rcube_mime::file_content_type($content, '', 'application/octet-stream', true, true));
        $this->assertSame('image/jpeg', \rcube_mime::file_content_type($file, '', 'application/octet-stream', false, true));
    }

    /**
     * Test get_mime_extensions()
     */
    public function test_get_mime_extensions()
    {
        $this->assertSame([], \rcube_mime::get_mime_extensions('unknown'));
        $this->assertSame(['gif'], \rcube_mime::get_mime_extensions('image/gif'));
        $this->assertSame(['pdf'], \rcube_mime::get_mime_extensions('application/pdf'));
        $this->assertSame(['jpg', 'jpeg', 'jpe'], \rcube_mime::get_mime_extensions('image/jpg'));
    }

    /**
     * Test image_content_type()
     */
    public function test_image_content_type()
    {
        $file = file_get_contents(INSTALL_PATH . 'program/resources/blocked.gif');
        $this->assertSame('image/gif', \rcube_mime::image_content_type($file));
    }

    /**
     * Test fix_mimetype()
     */
    public function test_fix_mimetype()
    {
        $this->assertSame('unknown', \rcube_mime::fix_mimetype('unknown'));
        $this->assertSame('application/pdf', \rcube_mime::fix_mimetype('pdf'));
        $this->assertSame('application/pdf', \rcube_mime::fix_mimetype('application/pdf.123'));
        $this->assertSame('image/jpeg', \rcube_mime::fix_mimetype('image/pjpeg'));
    }
}
