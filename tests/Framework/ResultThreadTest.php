<?php

namespace Roundcube\Tests\Framework;

use PHPUnit\Framework\TestCase;

/**
 * Test class to test rcube_result_thread class
 */
class ResultThreadTest extends TestCase
{
    /**
     * thread parser test
     */
    public function test_parse_thread()
    {
        $text = file_get_contents(__DIR__ . '/../src/imap_thread.txt');
        $object = new \rcube_result_thread('INBOX', $text);

        $this->assertFalse($object->is_empty(), 'Object is empty');
        $this->assertFalse($object->is_error(), 'Object is error');
        $this->assertSame(1721, $object->max(), 'Max message UID');
        $this->assertSame(1, $object->min(), 'Min message UID');
        $this->assertSame(731, $object->count(), 'Threads count');
        $this->assertSame(1721, $object->count_messages(), 'Messages count');
        $this->assertSame(1691, $object->exists(1720, true), 'Message exists');
        $this->assertTrue($object->exists(1720), 'Message exists (bool)');
        $this->assertSame(1, $object->get_element('FIRST'), 'Get first element');
        $this->assertSame(1719, $object->get_element('LAST'), 'Get last element');
        $this->assertSame(14, (int) $object->get_element(2), 'Get specified element');

        $tree = $object->get_tree();
        $expected = [
            4 => [
                18 => [
                    39 => [
                        100 => [],
                    ],
                ],
            ],
            5 => [
                6 => [],
                8 => [
                    11 => [],
                    13 => [
                        15 => [],
                    ],
                    465 => [],
                ],
                209 => [],
            ],
            19 => [
                314 => [],
            ],
        ];

        $this->assertSame([], $tree[1]);
        $this->assertSame([], $tree[2]);
        $this->assertSame([], $tree[14]);
        $this->assertSame([], $tree[3]);
        $this->assertSame($expected[4], $tree[4]);
        $this->assertSame($expected[5], $tree[5]);
        $this->assertSame($expected[19], $tree[19]);

        $clone = clone $object;
        $clone->filter([7]);
        $clone = $clone->get_tree();

        $this->assertSame(1, count($clone), 'Structure check');
        $this->assertSame(3, count($clone[7]), 'Structure check');
        $this->assertSame(0, count($clone[7][12]), 'Structure check');
        $this->assertSame(1, count($clone[7][167]), 'Structure check');
        $this->assertSame(0, count($clone[7][167][197]), 'Structure check');
        $this->assertSame(2, count($clone[7][458]), 'Structure check');
        $this->assertSame(1, count($clone[7][458][460]), 'Structure check');
        $this->assertSame(0, count($clone[7][458][460][463]), 'Structure check');
        $this->assertSame(1, count($clone[7][458][464]), 'Structure check');
        $this->assertSame(0, count($clone[7][458][464][471]), 'Structure check');

        $object->filter([784]);
        $this->assertSame(118, $object->count_messages(), 'Messages filter');
        $this->assertSame(1, $object->count(), 'Messages filter (count)');
    }

    /**
     * thread parser test (empty result)
     */
    public function test_parse_empty()
    {
        $object = new \rcube_result_thread('INBOX', '* THREAD');

        $this->assertTrue($object->is_empty(), 'Object is empty');
        $this->assertFalse($object->is_error(), 'Object is error');
        $this->assertNull($object->max(), 'Max message UID');
        $this->assertNull($object->min(), 'Min message UID');
        $this->assertSame(0, $object->count(), 'Threads count');
        $this->assertSame(0, $object->count_messages(), 'Messages count');
        $this->assertFalse($object->exists(1720, true), 'Message exists');
        $this->assertFalse($object->exists(1720), 'Message exists (bool)');
        $this->assertNull($object->get_element('FIRST'), 'Get first element');
        $this->assertNull($object->get_element('LAST'), 'Get last element');
        $this->assertNull($object->get_element(2), 'Get specified element');
    }

    /**
     * thread parser test with multiple untagged responses
     */
    public function test_parse_untagged()
    {
        $object = new \rcube_result_thread('INBOX', "* THREAD\r\n* FLAGS (\\Flagged \\Deleted)\r\n*OK [Test]");

        $this->assertTrue($object->is_empty(), 'Object is empty');
        $this->assertFalse($object->is_error(), 'Object is error');
        $this->assertSame('', $object->get_compressed());

        $object = new \rcube_result_thread('INBOX', "* THREAD (1)(2)\r\n* FLAGS (\\Flagged \\Deleted)\r\n*OK [Test]");

        $this->assertFalse($object->is_empty(), 'Object is empty');
        $this->assertFalse($object->is_error(), 'Object is error');
        $this->assertSame('1:2', $object->get_compressed());

        $object = new \rcube_result_thread('INBOX', "* FLAGS (\\Flagged \\Deleted)\r\n* THREAD (1)(2)\r\n*OK [Test]");

        $this->assertFalse($object->is_empty(), 'Object is empty');
        $this->assertFalse($object->is_error(), 'Object is error');
        $this->assertSame('1:2', $object->get_compressed());
    }

    /**
     * thread parser test with malformed (truncated) responses
     */
    public function test_parse_malformed()
    {
        foreach (['* THREAD (', '* THREAD (1', '* THREAD (1)(2 3', '* THREAD (1 (2 3)'] as $data) {
            $object = new \rcube_result_thread('INBOX', $data);

            $this->assertTrue($object->is_error(), 'Object is error: ' . $data);
            $this->assertTrue($object->is_empty(), 'Object is empty: ' . $data);
            $this->assertSame(0, $object->count(), 'Threads count: ' . $data);
        }

        // Re-using the same object after a malformed response
        $object = new \rcube_result_thread('INBOX', '* THREAD (');
        $this->assertTrue($object->is_error(), 'Object is error: reuse');

        $object->init('* THREAD (1)(2 3)');
        $this->assertFalse($object->is_error(), 'Object is not error: reuse');
        $this->assertSame(2, $object->count(), 'Threads count: reuse');
    }
}
