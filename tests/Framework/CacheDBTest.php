<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_cache_db class
 */
class CacheDBTest extends TestCase
{
    /**
     * Test common cache functionality
     */
    public function test_common_cache_operations()
    {
        $rcube = \rcube::get_instance();
        $db = $rcube->get_dbh();
        $db->query('DELETE FROM cache');

        $cache = new \rcube_cache_db(1, 'test', 60);

        // Set and get cache record
        $data = ['data'];

        $cache->set('test', $data);

        $this->assertSame($data, $cache->get('test'));

        $cache->close();

        $cache = new \rcube_cache_db(1, 'test', 60);

        $this->assertSame($data, $cache->get('test'));

        // Remove cached record
        $cache->remove('test');

        $this->assertNull($cache->get('test'));

        $cache->close();

        $cache = new \rcube_cache_db(1, 'test', 60);

        $this->assertNull($cache->get('test'));

        // Call expunge methods
        $cache->expunge();
    }

    /**
     * Test that an expired record is not used, also before it is removed
     */
    public function test_expired_record()
    {
        $rcube = \rcube::get_instance();
        $db = $rcube->get_dbh();
        $db->query('DELETE FROM cache');

        $cache = new \rcube_cache_db(1, 'test', 60);
        $cache->set('expired', ['old']);
        $cache->set('valid', ['new']);
        $cache->close();

        $db->query('UPDATE cache SET `expires` = ' . $db->now(-10) . ' WHERE `cache_key` = ?', 'test.expired');

        $cache = new \rcube_cache_db(1, 'test', 60);

        $this->assertNull($cache->get('expired'));
        $this->assertSame(['new'], $cache->get('valid'));

        // A record that never expires
        $cache = new \rcube_cache_db(1, 'test');
        $cache->set('forever', ['data']);
        $cache->close();

        $cache = new \rcube_cache_db(1, 'test');

        $this->assertSame(['data'], $cache->get('forever'));
    }
}
