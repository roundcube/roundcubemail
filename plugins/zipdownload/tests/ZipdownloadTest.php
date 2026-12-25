<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Roundcube\Tests\invokeMethod;
use function Roundcube\Tests\setProperty;

class ZipdownloadTest extends TestCase
{
    /**
     * Plugin object construction test
     */
    public function test_constructor()
    {
        $rcube = \rcube::get_instance();
        $plugin = new \zipdownload($rcube->plugins);

        $this->assertInstanceOf('zipdownload', $plugin);
        $this->assertInstanceOf('rcube_plugin', $plugin);
    }

    /**
     * Test names of the files in the zip archive
     */
    #[DataProvider('provide_convert_filename_cases')]
    public function test_convert_filename($input, $expected)
    {
        $plugin = new \zipdownload(\rcube::get_instance()->plugins);
        setProperty($plugin, 'charset', RCUBE_CHARSET);

        $this->assertSame($expected, invokeMethod($plugin, '_convert_filename', [$input]));
    }

    public static function provide_convert_filename_cases(): iterable
    {
        yield ['test.txt', 'test.txt'];
        yield ['Report 10/2026.pdf', 'Report 10-2026.pdf'];
        yield ['Re: Lunch', 'Re Lunch'];
        yield ['../../test.txt', '..-..-test.txt'];
        yield ['..\..\test.txt', '..-..-test.txt'];
        yield ["test\0\r\n.txt", 'test.txt'];
    }
}
