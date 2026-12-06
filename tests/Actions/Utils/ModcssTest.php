<?php

namespace Roundcube\Tests\Actions\Utils;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\HttpClientMock;
use Roundcube\Tests\OutputHtmlMock;

/**
 * Test class to test rcmail_action_utils_modcss
 */
class ModcssTest extends ActionTestCase
{
    /**
     * Test for run()
     */
    public function test_run()
    {
        $action = new \rcmail_action_utils_modcss();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'utils', 'modcss');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        // No input parameters
        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Unauthorized request', $output->getProperty('errorMessage'));
        $this->assertNull($output->getOutput());

        // Invalid url
        $_GET['_u'] = '****';
        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Unauthorized request', $output->getProperty('errorMessage'));
        $this->assertNull($output->getOutput());

        // Valid url but not "registered"
        $url = 'https://raw.githubusercontent.com/roundcube/roundcubemail/master/aaaaaaaaaa';
        $key = 'tmp-123.css';
        $_GET['_u'] = $key;

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Unauthorized request', $output->getProperty('errorMessage'));
        $this->assertNull($output->getOutput());

        // Valid url pointing to non-existing resource
        $_SESSION['modcssurls'][$key] = $url;

        HttpClientMock::setResponses([
            [404],
            [200, ['Content-Type' => 'text/css'], 'div.pre { display: none; }'],
        ]);

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(404, $output->getProperty('errorCode'));
        $this->assertSame('Invalid response returned by server', $output->getProperty('errorMessage'));
        $this->assertNull($output->getOutput());

        // Valid url pointing to an existing resource
        $url = 'https://raw.githubusercontent.com/roundcube/roundcubemail/master/program/resources/tinymce/content.css';
        $_SESSION['modcssurls'][$key] = $url;
        $_GET['_p'] = 'prefix';
        $_GET['_c'] = 'cid';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertNull($output->getProperty('errorCode'));
        $this->assertContains('Content-Type: text/css', $output->getProperty('headers'));
        $this->assertContains('X-Content-Type-Options: nosniff', $output->getProperty('headers'));
        $this->assertStringContainsString('#cid div.prefixpre', $output->getOutput());

        // Local network host (IPv4)
        $_SESSION['modcssurls'][$key] = 'http://127.0.0.1/test.css';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Local network host', $output->getProperty('errorMessage'));

        // Local network host (localhost)
        $_SESSION['modcssurls'][$key] = 'http://localhost/test.css';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Local network host', $output->getProperty('errorMessage'));

        // Unresolvable host
        $_SESSION['modcssurls'][$key] = 'http://unknown.unknown/test.css';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Invalid URL host', $output->getProperty('errorMessage'));

        // Local network host (IPv6)
        $_SESSION['modcssurls'][$key] = 'http://fc00--1.nip.io/test.css';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Local network host', $output->getProperty('errorMessage'));

        // Unsupported schema
        $_SESSION['modcssurls'][$key] = 'ftp://raw.githubusercontent.com/test.css';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertSame(403, $output->getProperty('errorCode'));
        $this->assertSame('Invalid URL', $output->getProperty('errorMessage'));

        // A CSS file has no HTML entities, the CSS parser handles CSS escapes and comments
        HttpClientMock::setResponses([
            [200, ['Content-Type' => 'text/css'], 'div.a { font-family: &quot;A&quot;; } div.b::before { content: "&lt;\"/* x */"; }'],
        ]);

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertNull($output->getProperty('errorCode'));
        $this->assertSame('#cid div.prefixb::before { content: "\26 lt;\"/* x */"; }', $output->getOutput());
    }

    /**
     * Test class to test rcmail_action_utils_modcss with admin curl options
     */
    public function test_admin_curl_options_are_kept()
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'text/css'], 'div.a { color: red; }')]));
        $stack->push(Middleware::history($history));

        \rcube::get_instance()->config->set('http_client', [
            'handler' => $stack,
            'curl' => [\CURLOPT_SSL_VERIFYPEER => false, \CURLOPT_LOW_SPEED_TIME => 5],
        ]);

        $action = new \rcmail_action_utils_modcss();
        $this->initOutput(\rcmail_action::MODE_HTTP, 'utils', 'modcss');
        $_GET['_u'] = 'tmp-curl.css';
        $_SESSION['modcssurls']['tmp-curl.css'] = 'https://raw.githubusercontent.com/roundcube/roundcubemail/master/x.css';

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $this->assertCount(1, $history);
        $curl = $history[0]['options']['curl'];
        $this->assertFalse($curl[\CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(5, $curl[\CURLOPT_LOW_SPEED_TIME]);
        $this->assertMatchesRegularExpression('/^raw\.githubusercontent\.com:443:\S+$/', $curl[\CURLOPT_RESOLVE][0]);
        $this->assertArrayNotHasKey(0, $curl);
    }
}
