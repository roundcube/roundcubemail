<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_imap_generic class
 */
class ImapGenericTest extends TestCase
{
    /**
     * Class constructor
     */
    public function test_class()
    {
        $object = new \rcube_imap_generic();

        $this->assertInstanceOf(\rcube_imap_generic::class, $object, 'Class constructor');
    }

    /**
     * Test for escape()
     */
    public function test_escape()
    {
        $this->assertSame('NIL', \rcube_imap_generic::escape(null));
        $this->assertSame('""', \rcube_imap_generic::escape(''));
        $this->assertSame('abc', \rcube_imap_generic::escape('abc'));
        $this->assertSame('"abc"', \rcube_imap_generic::escape('abc', true));
        $this->assertSame('"abc\"def"', \rcube_imap_generic::escape('abc"def'));
        $this->assertSame("{3}\r\na\nb", \rcube_imap_generic::escape("a\nb"));
    }

    /**
     * Test for sortHeaders()
     */
    public function test_sortHeaders()
    {
        $headers = [
            \rcube_message_header::from_array([
                'subject' => 'Test1',
                'timestamp' => time() - 100,
            ]),
            \rcube_message_header::from_array([
                'subject' => 'Re: Test2',
                'timestamp' => time(),
            ]),
        ];

        $result = \rcube_imap_generic::sortHeaders($headers, 'subject');

        $this->assertSame('Test1', $result[0]->subject);
        $this->assertSame('Re: Test2', $result[1]->subject);

        $result = \rcube_imap_generic::sortHeaders($headers, 'subject', 'DESC');

        $this->assertSame('Re: Test2', $result[0]->subject);
        $this->assertSame('Test1', $result[1]->subject);

        $result = \rcube_imap_generic::sortHeaders($headers, 'date', 'DESC');

        $this->assertSame('Re: Test2', $result[0]->subject);
        $this->assertSame('Test1', $result[1]->subject);
    }

    /**
     * Test for compressMessageSet()
     */
    public function test_compressMessageSet()
    {
        $result = \rcube_imap_generic::compressMessageSet([5, 4, 3]);
        $this->assertSame('3:5', $result);

        $result = \rcube_imap_generic::compressMessageSet([5, 4, 3, 10, 12, 13]);
        $this->assertSame('3:5,10,12:13', $result);

        $result = \rcube_imap_generic::compressMessageSet('1');
        $this->assertSame('1', $result);

        $result = \rcube_imap_generic::compressMessageSet('-1');
        $this->assertSame('INVALID', $result);
    }

    /**
     * Test for uncompressMessageSet()
     */
    public function test_uncompressMessageSet()
    {
        $result = \rcube_imap_generic::uncompressMessageSet(null);
        $this->assertSame([], $result);
        $this->assertCount(0, $result);

        $result = \rcube_imap_generic::uncompressMessageSet('1');
        $this->assertSame([1], $result);
        $this->assertCount(1, $result);

        $result = \rcube_imap_generic::uncompressMessageSet('1:3');
        $this->assertSame([1, 2, 3], $result);
        $this->assertCount(3, $result);
    }

    /**
     * Test for tokenizeResponse()
     */
    public function test_tokenizeResponse()
    {
        $response = "test brack[et] {1}\r\na {0}\r\n (item1 item2)";

        $result = \rcube_imap_generic::tokenizeResponse($response, 1);
        $this->assertSame('test', $result);

        $result = \rcube_imap_generic::tokenizeResponse($response, 1);
        $this->assertSame('brack[et]', $result);

        $result = \rcube_imap_generic::tokenizeResponse($response, 1);
        $this->assertSame('a', $result);

        $result = \rcube_imap_generic::tokenizeResponse($response, 1);
        $this->assertSame('', $result);

        $result = \rcube_imap_generic::tokenizeResponse($response, 1);
        $this->assertSame(['item1', 'item2'], $result);
    }

    /**
     * Test for tokenizeResponse() with unusual and invalid literals (#10507)
     *
     * @dataProvider provide_tokenizeResponse_literal_cases
     */
    #[DataProvider('provide_tokenizeResponse_literal_cases')]
    public function test_tokenizeResponse_literal($response, $expected)
    {
        $this->assertSame($expected, \rcube_imap_generic::tokenizeResponse($response));
        $this->assertSame('', $response);
    }

    /**
     * Data for test_tokenizeResponse_literal(): response, expected tokens
     */
    public static function provide_tokenizeResponse_literal_cases(): iterable
    {
        return [
            // execute() removes CRLF from the end of a response
            'empty literal at the end' => ['a {0}', ['a', '']],
            'truncated literal' => ["a {5}\r\nbc", ['a', 'bc']],
            'length out of the integer range' => ["a {99999999999999999999}\r\nbc", ['a', 'bc']],
            // Parsing stops on an invalid literal
            'not a number' => ["a (b {abc}\r\ncde) f", ['a', ['b']]],
            'number with a suffix' => ["a (b {2x}\r\ncde) f", ['a', ['b']]],
            'non-synchronizing literal, not allowed from a server' => ["a (b {2+}\r\ncde) f", ['a', ['b']]],
            'negative number' => ["a (b {-1}\r\ncde) f", ['a', ['b']]],
            'no length' => ["a (b {}\r\ncde) f", ['a', ['b']]],
            'no closing bracket' => ["a (b {2\r\ncde) f", ['a', ['b']]],
            'no line break' => ['a (b {2}cde) f', ['a', ['b']]],
        ];
    }

    /**
     * Test for fetchMIMEHeaders() splitting a long request
     *
     * @dataProvider provide_fetchMIMEHeaders_cases
     */
    #[DataProvider('provide_fetchMIMEHeaders_cases')]
    public function test_fetchMIMEHeaders($parts)
    {
        // A connection that records the commands and answers each part with a header of its own,
        // except the parts in $missing, which it leaves out
        $conn = new class extends \rcube_imap_generic {
            public $commands = [];
            public $response = [];
            public $missing = [];

            /**
             * @return int
             */
            #[\Override]
            protected function putLine($string, $endln = true, $anonymized = false)
            {
                $this->commands[] = $string;

                preg_match_all('/BODY\.PEEK\[([0-9.]+)\.MIME\]/', $string, $matches);
                $prefix = '* 1 FETCH (UID 10 ';
                foreach (array_diff($matches[1], $this->missing) as $part) {
                    $this->response[] = "{$prefix}BODY[{$part}.MIME] X-Part: {$part}\r\n";
                    $prefix = ' ';
                }
                $this->response[] = ")\r\n";

                return strlen($string);
            }

            #[\Override]
            protected function readLine($size = 1024)
            {
                return (string) array_shift($this->response);
            }
        };
        $conn->selected = 'INBOX';
        $conn->missing = array_slice($parts, 1, 1);

        $result = $conn->fetchMIMEHeaders('INBOX', 10, $parts);

        // every command stays within the length RFC 7162 recommends, and each part is asked for once
        $requested = [];
        foreach ($conn->commands as $command) {
            $this->assertLessThanOrEqual(8192, strlen($command));
            preg_match_all('/BODY\.PEEK\[([0-9.]+)\.MIME\]/', $command, $matches);
            $requested = array_merge($requested, $matches[1]);
        }
        $this->assertSame(array_map('strval', $parts), $requested);

        // every part gets its own headers, and the parts left out get none
        $expected = array_combine($parts, array_map(static fn ($id) => "X-Part: {$id}", $parts));
        $this->assertSame(array_diff_key($expected, array_flip($conn->missing)), $result);
    }

    /**
     * Data for test_fetchMIMEHeaders(): part identifiers
     */
    public static function provide_fetchMIMEHeaders_cases(): iterable
    {
        return [
            'no parts' => [[]],
            'many parts' => [range(1, 1000)],
            'deep parts' => [array_map(static fn ($i) => str_repeat('1.', 20) . $i, range(1, 200))],
        ];
    }

    /**
     * Test for fetchMIMEHeaders() with empty sections, answered as "" or NIL (e.g. Cyrus)
     */
    public function test_fetchMIMEHeaders_empty()
    {
        $conn = new class extends \rcube_imap_generic {
            public $response = [
                "* 1 FETCH (UID 10 BODY[1.MIME] \"\" BODY[2.MIME] {11}\r\n",
                "X-Part: 2\r\n",
                " BODY[3.MIME] NIL BODY[4.MIME] {11}\r\n",
                "X-Part: 4\r\n",
                ")\r\n",
                "A0001 OK Completed\r\n",
            ];

            /**
             * @return int
             */
            #[\Override]
            protected function putLine($string, $endln = true, $anonymized = false)
            {
                return strlen($string);
            }

            #[\Override]
            protected function readLine($size = 1024)
            {
                return (string) array_shift($this->response);
            }

            #[\Override]
            protected function readBytes($bytes)
            {
                return (string) array_shift($this->response);
            }
        };
        $conn->selected = 'INBOX';

        $result = $conn->fetchMIMEHeaders('INBOX', 10, [1, 2, 3, 4]);

        $this->assertSame(['1' => '', '2' => 'X-Part: 2', '3' => '', '4' => 'X-Part: 4'], $result);
    }

    /**
     * Test for fetchHeaders() reading the S/MIME type from the Content-Type header (#10398)
     */
    public function test_fetchHeaders_smime_type()
    {
        $headers = [
            1 => "Content-Type: application/pkcs7-mime; smime-type=signed-data;\r\n\tname=smime.p7m\r\n\r\n",
            2 => "Content-Type: application/pkcs7-mime;\r\n smime-type=\"Signed-Data\"; name=\"smime.p7m\"\r\n\r\n",
            3 => "Content-Type: application/x-pkcs7-mime; name=smime.p7m; smime-type=enveloped-data\r\n\r\n",
            4 => "Content-Type: application/pkcs7-mime; name=\"smime-type=signed-data.p7m\"\r\n\r\n",
            5 => "Content-Type: application/pkcs7-mime; name=smime.p7m\r\n\r\n",
            6 => "Content-Type: text/plain; charset=utf-8\r\n\r\n",
        ];

        $conn = new class extends \rcube_imap_generic {
            public $response = [];

            public function __construct()
            {
                // fetch() reads up to the tagged response only on an open connection
                $this->fp = fopen('php://memory', 'r');
            }

            /**
             * @return int
             */
            #[\Override]
            protected function putLine($string, $endln = true, $anonymized = false)
            {
                return strlen($string);
            }

            #[\Override]
            protected function readLine($size = 1024)
            {
                return (string) array_shift($this->response);
            }

            #[\Override]
            protected function readBytes($bytes)
            {
                return (string) array_shift($this->response);
            }
        };

        foreach ($headers as $id => $header) {
            $conn->response[] = "* {$id} FETCH (UID 1{$id} BODY[HEADER.FIELDS (CONTENT-TYPE)] {" . strlen($header) . "}\r\n";
            $conn->response[] = $header;
            $conn->response[] = ")\r\n";
        }
        $conn->response[] = "A0001 OK Completed\r\n";
        $conn->selected = 'INBOX';

        $result = $conn->fetchHeaders('INBOX', '1:6');

        $this->assertSame('application/pkcs7-mime', $result[1]->ctype);
        $this->assertSame('signed-data', $result[1]->smime_type);
        $this->assertSame('signed-data', $result[2]->smime_type);
        $this->assertSame('enveloped-data', $result[3]->smime_type);
        $this->assertNull($result[4]->smime_type);
        $this->assertNull($result[5]->smime_type);
        $this->assertNull($result[6]->smime_type);
        $this->assertSame('utf-8', $result[6]->charset);
    }

    /**
     * Test for decodeContent() with no encoding
     */
    public function test_decode_content_plain()
    {
        $content = "test uuencode encoded content\ntest uuencode encoded content";

        $this->runDecodeContent($content, $content, 0);
    }

    /**
     * Test for decodeContent() with base64 encoding
     */
    public function test_decode_content_base64()
    {
        $content = "test base64 encoded content\ntest base64 encoded content";
        $encoded = chunk_split(base64_encode($content), 10, "\r\n");

        $this->runDecodeContent($content, $encoded, 1);

        // Test some real-life example
        $content = file_get_contents(TESTS_DIR . 'src/test.pdf');
        $encoded = file_get_contents(TESTS_DIR . 'src/test.base64');

        $this->runDecodeContent($content, $encoded, 1, 2000);
        $this->runDecodeContent($content, $encoded, 1, 4000);
        $this->runDecodeContent($content, $encoded, 1, 6000);
    }

    /**
     * Test for decodeContent() with base64 encoding (multiple bodies)
     */
    public function test_decode_content_base64_multiple()
    {
        $expected = $content = str_repeat('a', 100);
        $encoded = chunk_split(base64_encode($content), 72, "\r\n");

        $expected .= ($content = str_repeat('b', 101));
        $encoded .= chunk_split(base64_encode($content), 72, "\r\n");

        $expected .= ($content = str_repeat('c', 102));
        $encoded .= chunk_split(base64_encode($content), 72, "\r\n");

        $expected .= ($content = str_repeat('d', 103));
        $encoded .= chunk_split(base64_encode($content), 72, "\r\n");

        $this->runDecodeContent($expected, $encoded, 1);
    }

    /**
     * Test for decodeContent() with quoted-printable encoding
     */
    public function test_decode_content_qp()
    {
        $content = "test quoted-printable\r\n\r\n żąśźć encoded content\r\ntest quoted-printable żąśźć encoded content";
        $encoded = \Mail_mimePart::quotedPrintableEncode($content, 12, "\r\n");

        $this->runDecodeContent($content, $encoded, 2);

        $content = file_get_contents(TESTS_DIR . '/src/test.pdf');
        $encoded = \Mail_mimePart::quotedPrintableEncode($content, 76, "\r\n");

        $this->runDecodeContent($content, $encoded, 2, strlen($encoded));
        $this->runDecodeContent($content, $encoded, 2, strlen($encoded) / 2);
    }

    /**
     * Test for decodeContent() with x-uuencode encoding
     */
    public function test_decode_content_uuencode()
    {
        $content = "test uuencode encoded content\ntest uuencode encoded content";
        $encoded = "begin 664 test.txt\r\n" . convert_uuencode($content) . 'end';

        $this->runDecodeContent($content, $encoded, 3);

        // Test some real-life example
        $content = file_get_contents(TESTS_DIR . 'src/test.pdf');
        $encoded = file_get_contents(TESTS_DIR . 'src/test.uuencode');

        $this->runDecodeContent($content, $encoded, 3, 2000);
        $this->runDecodeContent($content, $encoded, 3, 4000);
    }

    /**
     * Test for decodeContent() with no encoding, but formatted output
     */
    public function test_decode_content_formatted()
    {
        $content = "test \r\n plain text\tcontent\t\r\n test plain text content\t";

        $this->runDecodeContent(rtrim($content), $content, 4, true);
    }

    /**
     * Test handlePartBody() with a response cut short or a failed command
     */
    public function test_handlePartBody_incomplete()
    {
        $cases = [
            // complete, also the literal of a partial FETCH, and in chunks (base64)
            ["* 1 FETCH (UID 10 BODY[2] {6}\r\nABCDEF)\r\nA0001 OK Done\r\n", 'ABCDEF'],
            ["* 1 FETCH (UID 10 BODY[2]<0> {3}\r\nABC)\r\nA0001 OK Done\r\n", 'ABC', null, 3],
            ["* 1 FETCH (UID 10 BODY[2] {8}\r\nQUJDREVG)\r\nA0001 OK Done\r\n", 'ABCDEF', 'base64'],
            // the literal cut short by a dropped connection
            ["* 1 FETCH (UID 10 BODY[2] {6}\r\nABC", false],
            ["* 1 FETCH (UID 10 BODY[2] {8}\r\nQUJD", false, 'base64'],
            // no tagged response, or a failed command
            ["* 1 FETCH (UID 10 BODY[2] {6}\r\nABCDEF)\r\n", false],
            ["* 1 FETCH (UID 10 BODY[2] {6}\r\nABCDEF)\r\nA0001 NO Failed\r\n", false],
        ];

        foreach ($cases as $idx => $case) {
            $conn = new class extends \rcube_imap_generic {
                /**
                 * @return int
                 */
                #[\Override]
                protected function putLine($string, $endln = true, $anonymized = false)
                {
                    return strlen($string);
                }
            };

            $fp = fopen('php://memory', 'r+');
            fwrite($fp, $case[0]);
            rewind($fp);

            \Roundcube\Tests\setProperty($conn, 'fp', $fp, \rcube_imap_generic::class);
            \Roundcube\Tests\setProperty($conn, 'prefs', ['timeout' => 0], \rcube_imap_generic::class);
            $conn->selected = 'INBOX';

            $result = $conn->handlePartBody('INBOX', 10, true, '2', $case[2] ?? null, null, null, false, $case[3] ?? 0);

            $this->assertSame($case[1], $result, "Case {$idx}");
        }
    }

    /**
     * Helper to execute decodeCOntent() method in multiple variations of an input
     * and assert with the expected output
     */
    public function runDecodeContent($expected, $encoded, $mode, $size = null, $formatted = false)
    {
        $method = new \ReflectionMethod('rcube_imap_generic', 'decodeContent');

        // Make sure the method works with any chunk size
        for ($x = 1; $x <= strlen($encoded); $x++) {
            if ($size && $size != $x) {
                continue;
            }

            $decoded = $prev = '';
            $chunks = str_split($encoded, $x);

            foreach ($chunks as $idx => $chunk) {
                $decoded .= $method->invokeArgs(null, [$chunk, $mode, $idx == count($chunks) - 1, &$prev, $formatted]);
            }

            $this->assertSame($expected, $decoded, "Failed on chunk size of {$x}");
        }
    }

    /**
     * Test for status() and LIST-STATUS parsing, also with a name that has no value
     */
    public function test_status_responses()
    {
        $conn = new class extends \rcube_imap_generic {
            public $response = '';

            #[\Override]
            public function execute($command, $arguments = [], $options = 0, $filter = null)
            {
                return [self::ERROR_OK, $this->response];
            }

            #[\Override]
            public function getCapability($name)
            {
                return true;
            }
        };

        $conn->response = '* STATUS "INBOX" (MESSAGES 3 UNSEEN)';
        $this->assertSame(['MESSAGES' => '3'], $conn->status('INBOX'));

        $conn->response = "* LIST () \"/\" INBOX\r\n"
            . "* STATUS INBOX (MESSAGES 3 UNSEEN 1)\r\n"
            . "* LIST () \"/\" Sent\r\n"
            . "* STATUS Sent (MESSAGES 2 UNSEEN)\r\n"
            . "* LIST () \"/\" Junk\r\n"
            . '* STATUS Junk';

        $this->assertSame(
            ['INBOX' => ['MESSAGES' => '3', 'UNSEEN' => '1'], 'Sent' => ['MESSAGES' => '2'], 'Junk' => []],
            $conn->listMailboxes('', '*', ['MESSAGES', 'UNSEEN'])
        );
    }

    /**
     * Test for id() parsing, also with a field that has no value (#10513)
     */
    public function test_id()
    {
        $conn = new class extends \rcube_imap_generic {
            public $response = '';

            #[\Override]
            public function execute($command, $arguments = [], $options = 0, $filter = null)
            {
                return [self::ERROR_OK, $this->response];
            }
        };

        $conn->response = '* ID ("name" "Cyrus" "version" NIL)';
        $this->assertSame(['name' => 'Cyrus', 'version' => null], $conn->id());

        $conn->response = '* ID ("name" "Cyrus" "version")';
        $this->assertSame(['name' => 'Cyrus'], $conn->id());

        $conn->response = '* ID ("name")';
        $this->assertSame([], $conn->id());

        $conn->response = '* ID NIL';
        $this->assertSame([], $conn->id());
    }
}
