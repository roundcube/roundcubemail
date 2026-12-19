<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_mime_decode class
 */
class MimeDecodeTest extends TestCase
{
    /**
     * Test mail decode
     */
    public function test_decode()
    {
        $mail = file_get_contents(TESTS_DIR . 'src/mail0.eml');

        $decoder = new \rcube_mime_decode();

        $result = $decoder->decode($mail);

        $this->assertInstanceOf(\rcube_message_part::class, $result);
        $this->assertSame('multipart/mixed', $result->mimetype);
        $this->assertSame('=_8853bfb47b7da1852ac882e69cc724f3', $result->ctype_parameters['boundary']);
        $this->assertSame('8bit', $result->encoding);
        $this->assertSame(1413, $result->size);

        $this->assertCount(13, $result->headers);
        $this->assertSame('thomas@roundcube.net', $result->headers['x-sender']);

        $this->assertSame('=_8853bfb47b7da1852ac882e69cc724f3', $result->ctype_parameters['boundary']);

        $this->assertCount(3, $result->parts);
        $this->assertSame(11, $result->parts[2]->size);
        $this->assertSame('text/plain', $result->parts[2]->mimetype);
        $this->assertSame('lines_lf.txt', $result->parts[2]->filename);
    }

    /**
     * Test decoding of a multi-segment RFC2231 extended (encoded) filename.
     * Both the first segment (with charset'lang' prefix) and the continuation
     * segments must be rawurldecode()'d before concatenation.
     */
    public function test_decode_rfc2231_extended_continuation()
    {
        $mail = "Content-Type: text/plain\r\n"
            . "Content-Disposition: attachment;\r\n"
            . " filename*0*=UTF-8''%e2%82%ac;\r\n"
            . " filename*1*=%e2%82%ac\r\n"
            . "\r\n"
            . "body\r\n";

        $decoder = new \rcube_mime_decode();
        $result = $decoder->decode($mail);

        // Two euro signs, fully decoded (not left percent-encoded)
        $this->assertSame("\xe2\x82\xac\xe2\x82\xac", $result->filename);
    }

    /**
     * Test that plain (non-extended) RFC2231 continuation segments are kept
     * literal and not rawurldecode()'d.
     */
    public function test_decode_rfc2231_plain_continuation()
    {
        $mail = "Content-Type: text/plain\r\n"
            . "Content-Disposition: attachment;\r\n"
            . " filename*0=a%20;\r\n"
            . " filename*1=b\r\n"
            . "\r\n"
            . "body\r\n";

        $decoder = new \rcube_mime_decode();
        $result = $decoder->decode($mail);

        // Plain continuations are literal; the "%20" must NOT be decoded
        $this->assertSame('a%20b', $result->filename);
    }

    /**
     * Test that RFC2231 sections are joined in the order of their numbers,
     * not in the order they appear in the header
     */
    public function test_decode_rfc2231_continuation_order()
    {
        $mail = "Content-Type: text/plain\r\n"
            . "Content-Disposition: attachment;\r\n"
            . " filename*1*=%20b;\r\n"
            . " filename*0*=UTF-8''%e2%82%ac;\r\n"
            . " filename*2=\".txt\"\r\n"
            . "\r\n"
            . "body\r\n";

        $decoder = new \rcube_mime_decode();
        $result = $decoder->decode($mail);

        $this->assertSame("\xe2\x82\xac b.txt", $result->filename);
    }

    /**
     * Test that an RFC2231 parameter replaces a plain parameter with the same name,
     * instead of being appended to it
     */
    public function test_decode_rfc2231_with_plain_parameter()
    {
        $mail = "Content-Type: text/plain\r\n"
            . "Content-Disposition: attachment; filename=\"fallback.txt\";\r\n"
            . " filename*=UTF-8''%e2%82%ac.txt\r\n"
            . "\r\n"
            . "body\r\n";

        $decoder = new \rcube_mime_decode();
        $result = $decoder->decode($mail);

        $this->assertSame("\xe2\x82\xac.txt", $result->filename);
    }

    /**
     * Test parameter names with a hyphen and quoted parameter values with a semicolon
     */
    public function test_decode_parameters()
    {
        $mail = "Content-Type: application/pkcs7-mime; smime-type=signed-data;\r\n"
            . " name=\"a;b.p7m\"\r\n"
            . "Content-Disposition: attachment; filename=\"a;b.p7m\"\r\n"
            . "\r\n"
            . "body\r\n";

        $decoder = new \rcube_mime_decode();
        $result = $decoder->decode($mail);

        $this->assertSame(['smime-type' => 'signed-data', 'name' => 'a;b.p7m'], $result->ctype_parameters);
        $this->assertSame(['filename' => 'a;b.p7m'], $result->d_parameters);
        $this->assertSame('a;b.p7m', $result->filename);
    }

    /**
     * Test that a broken part (multipart without boundary) does not break the other parts
     */
    public function test_decode_broken_part()
    {
        $mail = "Content-Type: multipart/mixed; boundary=\"b1\"\r\n"
            . "\r\n"
            . "--b1\r\n"
            . "Content-Type: text/plain\r\n"
            . "\r\n"
            . "text\r\n"
            . "--b1\r\n"
            . "Content-Type: multipart/alternative\r\n"
            . "\r\n"
            . "no boundary\r\n"
            . "--b1\r\n"
            . "Content-Type: application/pdf; name=\"a.pdf\"\r\n"
            . "\r\n"
            . "pdf\r\n"
            . "--b1--\r\n";

        $warnings = [];
        set_error_handler(static function ($no, $str) use (&$warnings) {
            $warnings[] = $str;

            return true;
        });

        $decoder = new \rcube_mime_decode();
        $result = $decoder->decode($mail);

        restore_error_handler();

        $this->assertSame([], $warnings);
        $this->assertCount(3, $result->parts);
        $this->assertSame('2', $result->parts[1]->mime_id);
        $this->assertSame('text/plain', $result->parts[1]->mimetype);
        $this->assertSame('', $result->parts[1]->body);
        $this->assertSame('3', $result->parts[2]->mime_id);
        $this->assertSame('a.pdf', $result->parts[2]->filename);
    }

    /**
     * Test boundaries that start like another boundary, a missing last boundary,
     * other multipart types and repeated headers
     */
    public function test_decode_multipart()
    {
        $mail = "Content-Type: multipart/mixed; boundary=\"XYZ\"\r\n"
            . "\r\n"
            . "--XYZ\r\n"
            . "Content-Type: multipart/alternative; boundary=\"XYZ-alt\"\r\n"
            . "\r\n"
            . "--XYZ-alt\r\n"
            . "Content-Type: text/plain\r\n"
            . "\r\n"
            . "text\r\n"
            . "--XYZ-alt\r\n"
            . "Content-Type: text/html\r\n"
            . "\r\n"
            . "<b>html</b>\r\n"
            . "--XYZ-alt--\r\n"
            . "\r\n"
            . "--XYZ  \r\n"
            . "Content-Type: application/pdf; name=\"first.pdf\"\r\n"
            . "Content-Type: application/pdf; name=\"second.pdf\"\r\n"
            . "\r\n"
            . "pdf --XYZ\r\n"
            . "--XYZ--\r\n"
            . "epilogue\r\n";

        $decoder = new \rcube_mime_decode();
        $result = $decoder->decode($mail);

        $this->assertCount(2, $result->parts);
        $this->assertSame('multipart/alternative', $result->parts[0]->mimetype);
        $this->assertCount(2, $result->parts[0]->parts);
        $this->assertSame('1.2', $result->parts[0]->parts[1]->mime_id);
        $this->assertSame('<b>html</b>', $result->parts[0]->parts[1]->body);
        $this->assertSame('first.pdf', $result->parts[1]->filename);
        $this->assertSame('pdf --XYZ', $result->parts[1]->body);

        // missing last boundary, multipart/report and an unknown multipart type
        foreach (['report; report-type=delivery-status', 'x-unknown'] as $type) {
            $mail = "Content-Type: multipart/{$type}; boundary=b1\r\n"
                . "\r\n"
                . "--b1\r\n"
                . "Content-Type: text/plain\r\n"
                . "\r\n"
                . "text\r\n"
                . "--b1\r\n"
                . "Content-Type: application/pdf; name=\"a.pdf\"\r\n"
                . "\r\n"
                . "pdf\r\n";

            $result = $decoder->decode($mail);

            $this->assertCount(2, $result->parts);
            $this->assertSame('text', $result->parts[0]->body);
            $this->assertSame('a.pdf', $result->parts[1]->filename);
            $this->assertSame('pdf', $result->parts[1]->body);
        }
    }
}
