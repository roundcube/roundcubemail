<?php

namespace Roundcube\Tests\Browser\Logon;

use Roundcube\Tests\Browser\Components\App;
use Roundcube\Tests\Browser\TestCase;

class PreauthTest extends TestCase
{
    /**
     * Test logging in with a logon form older than its session (#8194)
     */
    public function testLoginWithOldForm()
    {
        $this->browse(static function ($browser) {
            // start logged out
            $browser->driver->manage()->deleteAllCookies();
            $browser->visit('/');

            // make the form "old" after two seconds instead of half the session lifetime
            $browser->script('rcmail.login_refresh_time = 2000');
            $browser->pause(3000);

            // the session the form was made with is gone, so its token is no longer valid
            $browser->driver->manage()->deleteCookieNamed('roundcube_sessid');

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
