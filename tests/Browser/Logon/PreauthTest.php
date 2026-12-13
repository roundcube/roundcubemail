<?php

namespace Roundcube\Tests\Browser\Logon;

use Roundcube\Tests\Browser\Components\App;
use Roundcube\Tests\Browser\TestCase;

class PreauthTest extends TestCase
{
    /**
     * Test logging in with the new session and token from the preauth action (#8194)
     */
    public function testLoginAfterPreauth()
    {
        $this->browse(function ($browser) {
            // start logged out
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit('/');

            $token = $browser->getEnv('request_token');

            // what the logon form does on submit when it may have outlived its session
            $browser->driver->executeAsyncScript(
                'var done = arguments[0];'
                . 'rcmail.http_get("preauth").always(function () {'
                . '    $("input[name=_token]").val(rcmail.env.request_token);'
                . '    done();'
                . '});'
            );

            $new_token = $browser->getEnv('request_token');
            $this->assertNotEmpty($new_token);
            $this->assertNotSame($token, $new_token);
            $this->assertSame($new_token, $browser->value('input[name="_token"]'));

            // log in with the new token
            $browser->type('_user', TESTS_USER);
            $browser->type('_pass', TESTS_PASS);
            $browser->click('button[type="submit"]');
            $browser->waitUntil('!rcmail.busy');

            $browser->with(new App(), static function ($browser) {
                $browser->assertEnv('task', 'mail');
            });
        });
    }
}
