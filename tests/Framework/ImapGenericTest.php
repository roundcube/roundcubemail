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
