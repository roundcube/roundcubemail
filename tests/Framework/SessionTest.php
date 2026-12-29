<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_session class
 */
class SessionTest extends TestCase
{
    /**
     * Test factory method
     */
    public function test_factory()
    {
        $rcube = \rcube::get_instance();

        // We cannot test DB session handler as it's initialization
        // will collide with already sent headers. Let's try php session.
        $rcube->config->set('session_storage', 'php');

        $session = \rcube_session::factory($rcube->config);

        $this->assertInstanceOf(\rcube_session_php::class, $session);

        // This method should not do any harm, just call it and expect no errors
        $session->reload();
    }

    /**
     * Test create_sid(), validateId() and read() of the prefetched session data
     */
    public function test_validate_id()
    {
        $session = new class(\rcube::get_instance()->config) extends \rcube_session_php {
            public $loads = 0;

            #[\Override]
            protected function load($key)
            {
                $this->loads++;

                if ($key === 'exists') {
                    $this->key = $key;
                    $this->vars = 'data';
                }

                return $this->vars ?: '';
            }
        };

        $this->assertFalse($session->validateId('unknown'));
        $this->assertTrue($session->validateId('exists'));
        $this->assertSame('data', $session->read('exists'));
        $this->assertSame(2, $session->loads);

        // Without validateId() the data is read from the store
        $this->assertSame('data', $session->read('exists'));
        $this->assertSame(3, $session->loads);

        // Redis and Memcache can return the previous session's data on a miss
        $this->assertFalse($session->validateId('unknown'));

        $this->assertNotEmpty($session->create_sid());
    }

    /**
     * Test when a session with no data changes is written, to extend its lifetime
     */
    #[DataProvider('provide_expiration_update_cases')]
    public function test_expiration_update($lifetime, $age, $expected)
    {
        // Database
        $db = $this->getMockBuilder(\rcube_db::class)->disableOriginalConstructor()
            ->onlyMethods(['query', 'now'])->getMock();
        $db->expects($this->exactly($expected ? 1 : 0))->method('query');

        $this->update_session(\rcube_session_db::class, ['db' => $db, 'table_name' => 'session'], $lifetime, $age);

        // Redis, Memcache and Memcached use different clients
        $stores = [
            \rcube_session_redis::class => 'redis',
            \rcube_session_memcache::class => 'memcache',
            \rcube_session_memcached::class => 'memcache',
        ];

        if (!defined('MEMCACHE_COMPRESSED')) {
            define('MEMCACHE_COMPRESSED', 2);
        }

        foreach ($stores as $class => $property) {
            $client = new class {
                public $writes = 0;

                public function setex(...$args)
                {
                    $this->writes++;
                    return true;
                }

                public function set(...$args)
                {
                    $this->writes++;
                    return true;
                }
            };

            $this->update_session($class, [$property => $client], $lifetime, $age);

            $this->assertSame($expected ? 1 : 0, $client->writes, $class);
        }
    }

    /**
     * Provides session lifetime, time since the last write, expected write
     */
    public static function provide_expiration_update_cases(): iterable
    {
        // The browser sends a keep-alive every 5 minutes
        yield 'keep-alive on time' => [600, 301, true];
        yield 'keep-alive a bit early' => [600, 295, true];
        yield 'recently written' => [600, 100, false];
        // The browser sends a keep-alive every 15 minutes
        yield 'long lifetime, keep-alive' => [7 * 86400, 900, true];
        yield 'long lifetime, recently written' => [7 * 86400, 300, false];
    }

    /**
     * Call update() with unchanged data on a session last written $age seconds ago
     */
    private function update_session($class, $props, $lifetime, $age)
    {
        $reflection = new \ReflectionClass($class);
        $session = $reflection->newInstanceWithoutConstructor();
        $props += ['lifetime' => $lifetime, 'expires_at' => time() - $age + $lifetime];

        foreach ($props as $name => $value) {
            $reflection->getProperty($name)->setValue($session, $value);
        }

        $reflection->getMethod('update')->invoke($session, 'key', 'data', 'data');
    }

    /**
     * Test unserialize() method
     */
    public function test_unserialize()
    {
        $rcube = \rcube::get_instance();

        $rcube->config->set('session_storage', 'php');

        $session = \rcube_session::factory($rcube->config);

        $this->assertSame([], $session->unserialize(''));
        $this->assertSame(
            ['ok' => true, 'name' => 'me', 'int' => 34],
            $session->unserialize('ok|b:1;name|s:2:"me";int|i:34;')
        );

        // Infinit loop fix
        $this->expectException(\Exception::class);
        $this->assertSame([], $session->unserialize('k1|s:-100:"x";'));
    }
}
