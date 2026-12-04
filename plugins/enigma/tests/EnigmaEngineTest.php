<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\TestCase;
use Roundcube\Tests\StderrMock;

use function Roundcube\Tests\setProperty;

class EnigmaEngineTest extends TestCase
{
    private const FPR_SENDER = '1A8F1E48B06B76C0C841D45CB97DCF13971A8FD1';
    private const FPR_GATEWAY = 'BA76C22811A7BCA51A53DE4AA449D0407C441532';
    private const FPR_TEAM = 'A08F7E48B06B76C0C841D45CB97DCF13971A8FD1';
    private const FPR_OTHER = '2F2B839FA9423689A0A06B927DC6F8707847F000';
    private const FPR_MISSING = '0000000000000000000000000000000000000001';
    private const FPR_MALLORY = 'CC0FFEE0CC0FFEE0CC0FFEE0CC0FFEE0CC0FFEE0';

    #[\Override]
    protected function tearDown(): void
    {
        \rcube::get_instance()->config->set('enigma_recipient_aliases', null);
    }

    /**
     * Test password_handler()
     */
    public function test_password_handler()
    {
        $rcube = \rcube::get_instance();
        $engine = new \enigma_engine();

        unset($_SESSION['enigma_pass']);

        $engine->password_handler();

        $this->assertFalse(array_key_exists('enigma_pass', $_SESSION)); // @phpstan-ignore-line
        $this->assertSame([], $engine->get_passwords());

        $_POST = ['_keyid' => 'abc', '_passwd' => '123<a>456'];

        $time = time();
        $engine->password_handler();

        $store = unserialize($rcube->decrypt($_SESSION['enigma_pass']));

        $this->assertCount(2, $store['ABC']);
        $this->assertSame('123<a>456', $store['ABC'][0]);
        $this->assertEqualsWithDelta($time, $store['ABC'][1], 1);
        $this->assertSame(['ABC' => '123<a>456'], $engine->get_passwords());
    }

    /**
     * Test get_recipient_alias()
     */
    public function test_get_recipient_alias()
    {
        $rcube = \rcube::get_instance();
        $engine = new \enigma_engine();

        $this->assertNull($engine->get_recipient_alias('user@example.com'));

        $rcube->config->set('enigma_recipient_aliases', [
            'example.com' => 'KEY1',
            'Boss@Example.com' => ['KEY2', 'KEY3'],
            'nobody@example.com' => null,
            'empty@example.com' => [],
            '*@example.net' => 'KEY4',
            '@example.info' => 'KEY5',
            '*.example.org' => 'KEY6',
            '*.mail.example.org' => 'KEY7',
            'bücher.de' => 'KEY8',
            'xn--mller-kva.de' => 'KEY9',
            '' => 'KEY10',
        ]);

        // A domain rule
        $this->assertSame(['KEY1'], $engine->get_recipient_alias('user@example.com'));
        $this->assertSame(['KEY1'], $engine->get_recipient_alias('User@EXAMPLE.com'));

        // An address rule has precedence over a domain rule
        $this->assertSame(['KEY2', 'KEY3'], $engine->get_recipient_alias('boss@example.com'));
        $this->assertSame(['KEY2', 'KEY3'], $engine->get_recipient_alias('BOSS@example.COM'));

        // A rule with no keys
        $this->assertSame([], $engine->get_recipient_alias('nobody@example.com'));
        $this->assertSame([], $engine->get_recipient_alias('empty@example.com'));

        // "*@domain" and "@domain" rules
        $this->assertSame(['KEY4'], $engine->get_recipient_alias('user@example.net'));
        $this->assertSame(['KEY5'], $engine->get_recipient_alias('user@example.info'));

        // A domain rule does not match subdomains or other domains
        $this->assertNull($engine->get_recipient_alias('user@sub.example.com'));
        $this->assertNull($engine->get_recipient_alias('user@badexample.com'));
        $this->assertNull($engine->get_recipient_alias('user@example.com.evil.test'));
        $this->assertNull($engine->get_recipient_alias('example.com'));
        $this->assertNull($engine->get_recipient_alias(''));

        // Subdomain rules, the rule for the longest parent domain is used
        $this->assertNull($engine->get_recipient_alias('user@example.org'));
        $this->assertSame(['KEY6'], $engine->get_recipient_alias('user@sub.example.org'));
        $this->assertSame(['KEY6'], $engine->get_recipient_alias('user@a.b.example.org'));
        $this->assertSame(['KEY6'], $engine->get_recipient_alias('user@mail.example.org'));
        $this->assertSame(['KEY7'], $engine->get_recipient_alias('user@a.mail.example.org'));

        // Internationalized domain names
        $this->assertSame(['KEY8'], $engine->get_recipient_alias('user@xn--bcher-kva.de'));
        $this->assertSame(['KEY8'], $engine->get_recipient_alias('user@bücher.de'));
        $this->assertSame(['KEY9'], $engine->get_recipient_alias('user@müller.de'));
    }

    /**
     * Test find_alias_keys()
     */
    public function test_find_alias_keys()
    {
        $rcube = \rcube::get_instance();

        $gateway = self::make_key(self::FPR_GATEWAY, 'pgp@example.com');
        $team = self::make_key(self::FPR_TEAM, ''); // no email address in the user ID
        $keys = [
            $gateway,
            $team,
            self::make_key('1111111111111111111111111111111111111111', 'a@test.com', ['revoked' => true]),
            self::make_key('2222222222222222222222222222222222222222', 'a@test.com', ['expired' => true]),
            self::make_key('3333333333333333333333333333333333333333', 'a@test.com', ['encrypt' => false]),
            self::make_key('4444444444444444444444444444444444444444', 'a@test.com', ['subkey_expired' => true]),
            self::make_key('5555555555555555555555555555555555555555', 'a@test.com', ['subkey_revoked' => true]),
            self::make_key('6666666666666666666666666666666666666666', 'a@test.com', ['uid_revoked' => true]),
            // two keys with the same long key ID
            self::make_key('77777777777777777777777700000000000000AA', 'a@test.com'),
            self::make_key('88888888888888888888888800000000000000AA', 'a@test.com'),
        ];

        $driver = self::get_driver($keys);
        $engine = self::get_engine($driver);

        $rcube->config->set('enigma_recipient_aliases', [
            'example.com' => self::FPR_GATEWAY,
            'nobody@example.com' => null,
            // a fingerprint with spaces, lower case and "0x" prefix
            'team@example.net' => [strtolower(chunk_split(self::FPR_TEAM, 4, ' ')), '0x' . self::FPR_GATEWAY],
            // a long key ID
            'longid@example.net' => substr(self::FPR_GATEWAY, -16),
            // the fingerprint of an encryption subkey (not accepted)
            'subkey@example.net' => strrev(self::FPR_GATEWAY),
            'missing@example.net' => [self::FPR_GATEWAY, self::FPR_MISSING],
            // invalid key IDs
            'short@example.net' => substr(self::FPR_GATEWAY, -8),
            'userid@example.net' => 'pgp@example.com',
            'int@example.net' => 123,
            'emptyid@example.net' => [''],
            'nested@example.net' => [[self::FPR_GATEWAY]],
            // keys that are not usable
            'revoked@test.com' => '1111111111111111111111111111111111111111',
            'expired@test.com' => '2222222222222222222222222222222222222222',
            'noencrypt@test.com' => '3333333333333333333333333333333333333333',
            'subexpired@test.com' => '4444444444444444444444444444444444444444',
            'subrevoked@test.com' => '5555555555555555555555555555555555555555',
            'uidrevoked@test.com' => '6666666666666666666666666666666666666666',
            'ambiguous@test.com' => '00000000000000AA',
        ]);

        // No rule for the recipient
        $this->assertNull($engine->find_alias_keys('user@other.com'));
        $this->assertSame([], $driver->patterns);

        // A rule with no keys
        $this->assertNull($engine->find_alias_keys('nobody@example.com'));
        $this->assertSame([], $driver->patterns);

        // The user ID of the key does not contain the recipient address
        $this->assertSame([$gateway], $engine->find_alias_keys('user@example.com'));
        $this->assertSame([self::FPR_GATEWAY], $driver->patterns);

        // More than one key, a key with no email address
        $this->assertSame([$team, $gateway], $engine->find_alias_keys('team@example.net'));
        $this->assertSame([$gateway], $engine->find_alias_keys('longid@example.net'));

        // Invalid key IDs, the keyring is not searched, the error is logged
        $expected = [
            'short' => "'7C441532'",
            'userid' => "'pgp@example.com'",
            'int' => '123',
            'emptyid' => "''",
            'nested' => 'array',
        ];

        foreach ($expected as $name => $value) {
            $driver->patterns = [];

            StderrMock::start();
            $result = $engine->find_alias_keys("{$name}@example.net");
            StderrMock::stop();

            $this->assertInstanceOf(\enigma_error::class, $result, $name);
            $this->assertSame(\enigma_error::INTERNAL, $result->getCode(), $name);
            $this->assertSame([], $driver->patterns, $name);
            $this->assertSame(
                "ERROR: Enigma plugin: Invalid key ID in enigma_recipient_aliases for {$name}@example.net: {$value}",
                trim(StderrMock::$output)
            );
        }

        // Keys that are not found or not usable
        $expected = [
            'missing@example.net' => self::FPR_MISSING,
            'subkey@example.net' => strrev(self::FPR_GATEWAY),
            'revoked@test.com' => '1111111111111111111111111111111111111111',
            'expired@test.com' => '2222222222222222222222222222222222222222',
            'noencrypt@test.com' => '3333333333333333333333333333333333333333',
            'subexpired@test.com' => '4444444444444444444444444444444444444444',
            'subrevoked@test.com' => '5555555555555555555555555555555555555555',
            'uidrevoked@test.com' => '6666666666666666666666666666666666666666',
            'ambiguous@test.com' => '00000000000000AA',
        ];

        foreach ($expected as $email => $keyid) {
            $result = $engine->find_alias_keys($email);

            $this->assertInstanceOf(\enigma_error::class, $result, $email);
            $this->assertSame(\enigma_error::KEYNOTFOUND, $result->getCode(), $email);
            $this->assertSame($email, $result->getData('missing'));
            $this->assertSame($keyid, $result->getData('keyid'));
        }
    }

    /**
     * Test find_alias_keys() with a key that has a copy of the configured key as a subkey.
     * Anybody can make such a key with the public key only.
     */
    public function test_find_alias_keys_with_subkey_copy()
    {
        $rcube = \rcube::get_instance();

        $gateway = self::make_key(self::FPR_GATEWAY, 'pgp@example.com');
        $mallory = self::make_key(self::FPR_MALLORY, 'mallory@attacker.test');

        $copy = new \enigma_subkey();
        $copy->fingerprint = self::FPR_GATEWAY;
        $copy->id = substr(self::FPR_GATEWAY, -16);
        $copy->usage = \enigma_key::CAN_AUTHENTICATE;
        $copy->revoked = false;
        array_splice($mallory->subkeys, 1, 0, [$copy]);

        $rcube->config->set('enigma_recipient_aliases', [
            'example.com' => self::FPR_GATEWAY,
            'example.net' => substr(self::FPR_GATEWAY, -16),
        ]);

        // Only the other key is in the keyring
        $engine = self::get_engine(self::get_driver([$mallory]));

        foreach (['user@example.com', 'user@example.net'] as $email) {
            $result = $engine->find_alias_keys($email);

            $this->assertInstanceOf(\enigma_error::class, $result, $email);
            $this->assertSame(\enigma_error::KEYNOTFOUND, $result->getCode(), $email);
        }

        // Both keys are in the keyring
        $engine = self::get_engine(self::get_driver([$mallory, $gateway]));

        $this->assertSame([$gateway], $engine->find_alias_keys('user@example.com'));
        $this->assertSame([$gateway], $engine->find_alias_keys('user@example.net'));
    }

    /**
     * Test encrypt_message() for a draft with no From address
     */
    public function test_encrypt_message_with_no_from()
    {
        $rcube = \rcube::get_instance();

        // A key with no email address must not be used for an empty address
        $driver = self::get_driver([self::make_key(self::FPR_TEAM, '')]);
        $engine = self::get_engine($driver);

        $rcube->config->set('enigma_recipient_aliases', ['example.com' => self::FPR_TEAM]);

        $message = new \Mail_mime();
        $message->addTo('user@example.com');
        $message->setTXTBody('test body');

        $result = $engine->encrypt_message($message, null, true);

        $this->assertInstanceOf(\enigma_error::class, $result);
        $this->assertSame(\enigma_error::KEYNOTFOUND, $result->getCode());
        $this->assertNull($driver->encrypt_keys);
        $this->assertSame([], $driver->patterns);
        $this->assertSame('test body', $message->getTXTBody());
    }

    /**
     * Test encrypt_message() with enigma_recipient_aliases
     */
    public function test_encrypt_message_with_aliases()
    {
        $rcube = \rcube::get_instance();

        $sender = self::make_key(self::FPR_SENDER, 'sender@example.com');
        $gateway = self::make_key(self::FPR_GATEWAY, 'pgp@example.com');
        $other = self::make_key(self::FPR_OTHER, 'other@domain.test');
        $user1 = self::make_key(self::FPR_TEAM, 'user1@example.com');

        $driver = self::get_driver([$sender, $gateway, $other, $user1]);
        $engine = self::get_engine($driver);

        $rcube->config->set('enigma_recipient_aliases', ['example.com' => self::FPR_GATEWAY]);

        // The sender's own key, the alias key for both example.com recipients
        // (also if a recipient has an own key), the key of the other recipient
        $message = self::make_message();
        $result = $engine->encrypt_message($message);

        $this->assertNull($result);
        $this->assertSame([$sender, $gateway, $gateway, $other], $driver->encrypt_keys);
        $this->assertSame('encrypted', $message->getTXTBody());

        // No key server lookup for recipients with an alias
        $this->assertSame(['sender@example.com', 'other@domain.test'], $engine->synced);

        // A draft is encrypted with the sender's key only
        $driver->encrypt_keys = null;
        $message = self::make_message();
        $result = $engine->encrypt_message($message, null, true);

        $this->assertNull($result);
        $this->assertSame([$sender], $driver->encrypt_keys);

        // An alias key is not found: no encryption
        $rcube->config->set('enigma_recipient_aliases', ['example.com' => self::FPR_MISSING]);
        $driver->encrypt_keys = null;
        $engine->synced = null;
        $message = self::make_message();
        $result = $engine->encrypt_message($message);

        $this->assertInstanceOf(\enigma_error::class, $result);
        $this->assertSame(\enigma_error::KEYNOTFOUND, $result->getCode());
        $this->assertSame('user1@example.com', $result->getData('missing'));
        $this->assertSame(self::FPR_MISSING, $result->getData('keyid'));
        $this->assertNull($driver->encrypt_keys);
        $this->assertNull($engine->synced);
        $this->assertSame('test body', $message->getTXTBody());

        // No aliases: the regular key lookup
        $rcube->config->set('enigma_recipient_aliases', null);
        $message = self::make_message();
        $result = $engine->encrypt_message($message);

        $this->assertInstanceOf(\enigma_error::class, $result);
        $this->assertSame(\enigma_error::KEYNOTFOUND, $result->getCode());
        $this->assertSame('user2@example.com', $result->getData('missing'));
        $this->assertNull($result->getData('keyid'));
        $this->assertSame(['sender@example.com', 'user1@example.com', 'user2@example.com', 'other@domain.test'], $engine->synced);
    }

    /**
     * Create a message for encryption tests
     */
    private static function make_message(): \Mail_mime
    {
        $message = new \Mail_mime();
        $message->setFrom('sender@example.com');
        $message->addTo('user1@example.com, user2@example.com');
        $message->addCc('other@domain.test');
        $message->setTXTBody('test body');

        return $message;
    }

    /**
     * Create a key with a primary (signing) key and an encryption subkey
     */
    private static function make_key(string $fingerprint, string $email, array $options = []): \enigma_key
    {
        $user = new \enigma_userid();
        $user->name = 'Test';
        $user->email = $email;
        $user->valid = true;
        $user->revoked = !empty($options['uid_revoked']);

        $primary = new \enigma_subkey();
        $primary->id = substr($fingerprint, -16);
        $primary->fingerprint = $fingerprint;
        $primary->usage = \enigma_key::CAN_SIGN | \enigma_key::CAN_CERTIFY;
        $primary->revoked = !empty($options['revoked']);
        $primary->created = new \DateTime('-1 year');
        $primary->expires = !empty($options['expired']) ? new \DateTime('-1 day') : null;

        $subkey = new \enigma_subkey();
        $subkey->fingerprint = strrev($fingerprint);
        $subkey->id = substr($subkey->fingerprint, -16);
        $subkey->usage = ($options['encrypt'] ?? true) ? \enigma_key::CAN_ENCRYPT : \enigma_key::CAN_AUTHENTICATE;
        $subkey->revoked = !empty($options['subkey_revoked']);
        $subkey->created = new \DateTime('-1 year');
        $subkey->expires = !empty($options['subkey_expired']) ? new \DateTime('-1 day') : null;

        $key = new \enigma_key();
        $key->users = [$user];
        $key->subkeys = [$primary, $subkey];
        $key->id = $primary->id;
        $key->name = $email ? "Test <{$email}>" : 'Test';

        return $key;
    }

    /**
     * Create an engine with the specified driver, and with no key server lookups
     */
    private static function get_engine(\enigma_driver $driver)
    {
        $engine = new class extends \enigma_engine {
            /** @var ?array Recipients of the last sync_keys() call */
            public $synced;

            #[\Override]
            protected function sync_keys($recipients)
            {
                $this->synced = array_values($recipients);
            }
        };

        setProperty($engine, 'pgp_driver', $driver, \enigma_engine::class);

        return $engine;
    }

    /**
     * Create a driver that returns all specified keys on a key search
     * (to make sure the engine checks the search result)
     */
    private static function get_driver(array $keys)
    {
        $driver = new class('test') extends \enigma_driver {
            /** @var array Keys in the keyring */
            public $keys = [];
            /** @var array Patterns of list_keys() calls */
            public $patterns = [];
            /** @var ?array Keys of the last encrypt() call */
            public $encrypt_keys;
            /** @var string User name */
            public $user;

            #[\Override]
            public function __construct($user)
            {
                $this->user = $user;
            }

            #[\Override]
            public function init()
            {
                return null;
            }

            #[\Override]
            public function encrypt($text, $keys, $sign_key = null)
            {
                $this->encrypt_keys = $keys;

                return 'encrypted';
            }

            #[\Override]
            public function decrypt($text, $keys = [], &$signature = null)
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function sign($text, $key, $mode = null)
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function verify($text, $signature)
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function import($content, $isfile = false, $passwords = [])
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function export($key, $with_private = false, $passwords = [])
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function list_keys($pattern = '')
            {
                $this->patterns[] = $pattern;

                return $this->keys;
            }

            #[\Override]
            public function get_key($keyid)
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function gen_key($data)
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function delete_key($keyid)
            {
                return new \enigma_error(\enigma_error::INTERNAL);
            }

            #[\Override]
            public function signature_algorithm()
            {
                return 'sha256';
            }
        };

        $driver->keys = $keys;

        return $driver;
    }
}
