<?php

namespace Roundcube\Plugins\Tests;

use PHPUnit\Framework\TestCase;

class AttachmentReminderTest extends TestCase
{
    /**
     * Plugin object construction test
     */
    public function test_constructor()
    {
        $rcube = \rcube::get_instance();
        $plugin = new \attachment_reminder($rcube->plugins);

        $this->assertInstanceOf('attachment_reminder', $plugin);
        $this->assertInstanceOf('rcube_plugin', $plugin);

        $plugin->init();
    }

    /**
     * Test prefs_list() method
     */
    public function test_prefs_list()
    {
        $rcube = \rcube::get_instance();
        $plugin = new \attachment_reminder($rcube->plugins);

        $args = ['section' => 'compose', 'blocks' => ['main' => ['options' => []]]];

        $result = $plugin->prefs_list($args);

        $this->assertSame(
            '<label for="rcmfd_attachment_reminder">Remind about forgotten attachments</label>',
            $result['blocks']['main']['options']['attachment_reminder']['title']
        );
        $this->assertSame(
            '<input name="_attachment_reminder" id="rcmfd_attachment_reminder" value="1" type="checkbox">',
            $result['blocks']['main']['options']['attachment_reminder']['content']
        );
        $this->assertSame(
            '<label for="rcmfd_attachment_reminder_keywords">Attachment reminder keywords (comma-separated)</label>',
            $result['blocks']['main']['options']['attachment_reminder_keywords']['title']
        );
        $this->assertSame(
            '<input name="_attachment_reminder_keywords" id="rcmfd_attachment_reminder_keywords" size="60"'
                . ' placeholder="attachment,file,attach,attached,attaching,enclosed,CV,cover letter" value="" type="text">',
            $result['blocks']['main']['options']['attachment_reminder_keywords']['content']
        );

        $rcube->config->set('attachment_reminder_keywords', ['Anhang', 'pièce jointe', '<b>']);

        $result = $plugin->prefs_list($args);

        $this->assertStringContainsString(
            ' value="Anhang, pièce jointe, &lt;b&gt;"',
            $result['blocks']['main']['options']['attachment_reminder_keywords']['content']
        );

        $rcube->config->set('dont_override', ['attachment_reminder_keywords']);

        $result = $plugin->prefs_list($args);

        $rcube->config->set('dont_override', []);
        $rcube->config->set('attachment_reminder_keywords', null);

        $this->assertSame(['attachment_reminder'], array_keys($result['blocks']['main']['options']));
    }

    /**
     * Test prefs_save() method
     */
    public function test_prefs_save()
    {
        $rcube = \rcube::get_instance();
        $plugin = new \attachment_reminder($rcube->plugins);

        $_POST = [];
        $args = ['section' => 'compose', 'prefs' => []];

        $result = $plugin->prefs_save($args);

        $this->assertFalse($result['prefs']['attachment_reminder']);

        $_POST = ['_attachment_reminder' => 1];

        $result = $plugin->prefs_save($args);

        $this->assertTrue($result['prefs']['attachment_reminder']);
        $this->assertSame([], $result['prefs']['attachment_reminder_keywords']);

        $_POST = ['_attachment_reminder_keywords' => ' Anhang, pièce jointe,,Anhang,0, '];

        $result = $plugin->prefs_save($args);

        $this->assertSame(['Anhang', 'pièce jointe', '0'], $result['prefs']['attachment_reminder_keywords']);
    }
}
