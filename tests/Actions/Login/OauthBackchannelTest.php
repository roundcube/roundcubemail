<?php

namespace Roundcube\Tests\Actions\Login;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\OutputHtmlMock;
use Roundcube\Tests\StderrMock;

/**
 * Test class to test rcmail_action_login_oauth_backchannel
 */
class OauthBackchannelTest extends ActionTestCase
{
    /**
     * Test run
     */
    public function test_run_backchannel()
    {
        \rcmail::get_instance()->oauth = \rcmail_oauth::get_instance();

        $action = new \rcmail_action_login_oauth_backchannel();
        $output = $this->initOutput(\rcmail_action::MODE_HTTP, 'login', 'backchannel');

        $this->assertInstanceOf(\rcmail_action::class, $action);
        $this->assertTrue($action->checks());

        $this->runAndAssert($action, OutputHtmlMock::E_EXIT);

        $headers = [
            'Content-Type: application/json; charset=UTF-8',
            'Cache-Control: no-store',
        ];
        $this->assertSame($headers, $output->headers);
        $this->assertSame('{"error":"invalid_request","error_description":"Error, no action"}', $output->output);
        $this->assertSame(400, http_response_code());

        $this->markTestIncomplete();
    }
}
