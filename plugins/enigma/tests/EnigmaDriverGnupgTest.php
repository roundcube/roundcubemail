<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\TestCase;

use function Roundcube\Tests\invokeMethod;

class EnigmaDriverGnupgTest extends TestCase
{
    /**
     * Test constructor
     */
    public function test_constructor()
    {
        $rcube = \rcube::get_instance();
        $plugin = new \enigma_driver_gnupg($rcube->user);

        $this->assertInstanceOf('enigma_driver', $plugin);
    }

    /**
     * Test parse_key()
     */
    public function test_parse_key()
    {
        $rcube = \rcube::get_instance();
        $driver = new \enigma_driver_gnupg($rcube->user);

        $subkey = new \Crypt_GPG_SubKey([
            'id' => 'A449D0407C441532',
            'fingerprint' => 'BA76C22811A7BCA51A53DE4AA449D0407C441532',
            'canSign' => true,
        ]);

        $gpg_key = new \Crypt_GPG_Key();
        $gpg_key->addSubKey($subkey);
        $gpg_key->addUserId(new \Crypt_GPG_UserId('Gateway (OpenPGP) <pgp@example.com>'));

        $key = invokeMethod($driver, 'parse_key', [$gpg_key]);

        $this->assertSame('A449D0407C441532', $key->id);
        $this->assertSame('Gateway <pgp@example.com>', $key->name);
        $this->assertSame('pgp@example.com', $key->users[0]->email);

        // A user ID with no email address
        $gpg_key = new \Crypt_GPG_Key();
        $gpg_key->addSubKey($subkey);
        $gpg_key->addUserId(new \Crypt_GPG_UserId('Agency Gateway (OpenPGP)'));

        $key = invokeMethod($driver, 'parse_key', [$gpg_key]);

        $this->assertSame('Agency Gateway', $key->name);
        $this->assertSame('', (string) $key->users[0]->email);
    }
}
