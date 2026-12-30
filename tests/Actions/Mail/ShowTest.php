<?php

namespace Roundcube\Tests\Actions\Mail;

use Roundcube\Tests\ActionTestCase;
use Roundcube\Tests\MessageMock;

use function Roundcube\Tests\setProperty;

/**
 * Test class to test rcmail_action_mail_show
 */
class ShowTest extends ActionTestCase
{
    /**
     * Class constructor
     */
    public function test_class()
    {
        $object = new \rcmail_action_mail_show();

        $this->assertInstanceOf(\rcmail_action::class, $object);
    }

    /**
     * Test lazy loading of the image thumbnails in message_body()
     */
    public function test_message_body_image_thumbnails()
    {
        $action = new \rcmail_action_mail_show();
        $this->initOutput(\rcmail_action::MODE_HTTP, 'mail', 'show');

        $message = new MessageMock(123);
        foreach (['2' => 'image/png', '3' => 'image/x-test'] as $mime_id => $mimetype) {
            $part = new \rcube_message_part();
            $part->mime_id = (string) $mime_id;
            $part->mimetype = $mimetype;
            $part->filename = "image{$mime_id}";
            $part->size = 100;

            $message->mime_parts[$mime_id] = $part;
            $message->attachments[] = $part;
        }

        setProperty($action, 'MESSAGE', $message);
        setProperty($action, 'CLIENT_MIMETYPES', ['image/png']);
        setProperty($action, 'PRINT_MODE', false);

        try {
            $images = self::getHTMLXPath($action->message_body(['id' => 'messagebody']))->query('//img[@class="image-thumbnail"]');

            $this->assertCount(2, $images);
            $this->assertSame('lazy', $images[0]->getAttribute('loading'));
            // This one is hidden until it is loaded, a browser would never load it if it was lazy
            $this->assertFalse($images[1]->hasAttribute('loading'));
            $this->assertTrue($images[1]->hasAttribute('onload'));

            // The print view needs all images
            setProperty($action, 'PRINT_MODE', true);
            $images = self::getHTMLXPath($action->message_body(['id' => 'messagebody']))->query('//img[@class="image-thumbnail"]');

            $this->assertCount(2, $images);
            $this->assertFalse($images[0]->hasAttribute('loading'));
            $this->assertFalse($images[1]->hasAttribute('loading'));
        } finally {
            setProperty($action, 'MESSAGE', null);
            setProperty($action, 'CLIENT_MIMETYPES', []);
            setProperty($action, 'PRINT_MODE', false);
        }
    }
}
