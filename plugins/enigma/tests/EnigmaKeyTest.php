<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\TestCase;

class EnigmaKeyTest extends TestCase
{
    /**
     * Test "empty" key
     */
    public function test_empty_key()
    {
        $key = new \enigma_key();

        $this->assertInstanceOf('enigma_key', $key);
        $this->assertSame(\enigma_key::TYPE_UNKNOWN, $key->get_type());
        $this->assertFalse($key->is_revoked());
        $this->assertFalse($key->is_valid());
        $this->assertFalse($key->is_private());
        $this->assertNull($key->find_subkey('test@domain.com', \enigma_key::CAN_SIGN));

        $this->assertSame('89E037A5', $key::format_id('04622F2089E037A5'));
        $this->assertFalse($key->has_id('04622F2089E037A5'));
        $this->assertNull($key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        // TODO: format_fingerprint();
    }

    /**
     * Test has_id(), find_subkey() and find_valid_subkey()
     */
    public function test_has_id_and_find_subkey()
    {
        $user = new \enigma_userid();
        $user->email = 'pgp@example.com';
        $user->valid = true;
        $user->revoked = false;

        $primary = new \enigma_subkey();
        $primary->id = 'A449D0407C441532';
        $primary->fingerprint = 'BA76C22811A7BCA51A53DE4AA449D0407C441532';
        $primary->usage = \enigma_key::CAN_SIGN | \enigma_key::CAN_CERTIFY;
        $primary->revoked = false;

        $subkey = new \enigma_subkey();
        $subkey->id = '7DC6F8707847F000';
        $subkey->fingerprint = '2F2B839FA9423689A0A06B927DC6F8707847F000';
        $subkey->usage = \enigma_key::CAN_ENCRYPT;
        $subkey->revoked = false;

        $key = new \enigma_key();
        $key->users = [$user];
        $key->subkeys = [$primary, $subkey];

        $this->assertTrue($key->has_id('BA76C22811A7BCA51A53DE4AA449D0407C441532'));
        $this->assertTrue($key->has_id('ba76c22811a7bca51a53de4aa449d0407c441532'));
        $this->assertTrue($key->has_id('A449D0407C441532'));
        $this->assertFalse($key->has_id('7C441532'));
        $this->assertFalse($key->has_id('pgp@example.com'));
        $this->assertFalse($key->has_id(''));
        // Subkeys are not checked
        $this->assertFalse($key->has_id('2F2B839FA9423689A0A06B927DC6F8707847F000'));
        $this->assertFalse($key->has_id('7DC6F8707847F000'));

        $this->assertSame($subkey, $key->find_subkey('pgp@example.com', \enigma_key::CAN_ENCRYPT));
        $this->assertSame($subkey, $key->find_subkey('PGP@example.com', \enigma_key::CAN_ENCRYPT));
        $this->assertNull($key->find_subkey('user@example.com', \enigma_key::CAN_ENCRYPT));
        $this->assertSame($subkey, $key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        $this->assertSame($primary, $key->find_valid_subkey(\enigma_key::CAN_SIGN));
        $this->assertNull($key->find_valid_subkey(\enigma_key::CAN_AUTHENTICATE));

        // A user ID with no email address
        $user->email = '';
        $this->assertSame($subkey, $key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        $this->assertNull($key->find_subkey('pgp@example.com', \enigma_key::CAN_ENCRYPT));

        // An expired or revoked encryption subkey
        $subkey->expires = new \DateTime('-1 day');
        $this->assertNull($key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        $subkey->expires = null;
        $subkey->revoked = true;
        $this->assertNull($key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        $subkey->revoked = false;

        // An expired or revoked primary key
        $primary->expires = new \DateTime('-1 day');
        $this->assertNull($key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        $primary->expires = new \DateTime('+1 day');
        $this->assertSame($subkey, $key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        $primary->revoked = true;
        $this->assertNull($key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
        $primary->revoked = false;

        // No valid user ID
        $user->revoked = true;
        $this->assertNull($key->find_valid_subkey(\enigma_key::CAN_ENCRYPT));
    }
}
