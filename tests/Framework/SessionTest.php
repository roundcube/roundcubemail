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

    /**
     * Test that an unchanged DB session is refreshed in time for the next keep-alive request
     */
    #[DataProvider('provide_db_update_cases')]
    public function test_db_update($lifetime, $elapsed, $expected)
    {
        $db = $this->getMockBuilder(\rcube_db::class)->disableOriginalConstructor()
            ->onlyMethods(['query', 'now'])->getMock();
        $db->method('now')->willReturn('now()');
        $db->expects($expected ? $this->once() : $this->never())->method('query');

        $session = (new \ReflectionClass(\rcube_session_db::class))->newInstanceWithoutConstructor();

        $props = [
            [\rcube_session_db::class, 'db', $db],
            [\rcube_session_db::class, 'table_name', 'session'],
            [\rcube_session::class, 'lifetime', $lifetime],
            [\rcube_session::class, 'expires_at', microtime(true) + $lifetime - $elapsed],
        ];

        foreach ($props as [$class, $name, $value]) {
            (new \ReflectionProperty($class, $name))->setValue($session, $value);
        }

        $method = new \ReflectionMethod(\rcube_session_db::class, 'update');

        $this->assertTrue($method->invoke($session, 'sid', 'a', 'a'));
    }

    public static function provide_db_update_cases(): iterable
    {
        // lifetime, seconds since the last update, expect an UPDATE query
        return [
            'short lifetime, keep-alive a bit early' => [120, 55, true],
            'short lifetime, too recent' => [120, 30, false],
            'long lifetime, capped at 30 min' => [86400, 700, true],
            'long lifetime, too recent' => [86400, 300, false],
        ];
    }
}
