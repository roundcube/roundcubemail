<?php

/**
 * Attachment Reminder
 *
 * A plugin that reminds a user to attach the files
 *
 * @author Thomas Yu - Sian, Liu
 * @author Aleksander Machniak <machniak@kolabsys.com>
 *
 * Copyright (C) 2013 Thomas Yu - Sian, Liu
 * Copyright (C) Kolab Systems AG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>
 */

class attachment_reminder extends rcube_plugin
{
    public $task = 'mail|settings';
    public $noajax = true;

    /**
     * Plugin initialization
     */
    #[\Override]
    public function init()
    {
        $rcmail = rcmail::get_instance();

        if ($rcmail->task == 'mail' && $rcmail->action == 'compose') {
            if ($rcmail->config->get('attachment_reminder')) {
                $this->include_script('attachment_reminder.js');
                $this->add_texts('localization/', ['keywords', 'forgotattachment', 'missingattachment']);
                $rcmail->output->add_label('addattachment', 'send');

                if ($keywords = $rcmail->config->get('attachment_reminder_keywords')) {
                    $rcmail->output->set_env('attachment_reminder_keywords', $keywords);
                }
            }
        }

        if ($rcmail->task == 'settings') {
            $dont_override = $rcmail->config->get('dont_override', []);

            if (
                !in_array('attachment_reminder', $dont_override)
                || !in_array('attachment_reminder_keywords', $dont_override)
            ) {
                $this->add_hook('preferences_list', [$this, 'prefs_list']);
                $this->add_hook('preferences_save', [$this, 'prefs_save']);
            }
        }
    }

    /**
     * 'preferences_list' hook handler
     *
     * @param array $args Hook arguments
     *
     * @return array Hook arguments
     */
    public function prefs_list($args)
    {
        if ($args['section'] == 'compose') {
            $this->add_texts('localization/');
            $config = rcube::get_instance()->config;
            $dont_override = $config->get('dont_override', []);

            if (!in_array('attachment_reminder', $dont_override)) {
                $reminder = $config->get('attachment_reminder');
                $field_id = 'rcmfd_attachment_reminder';
                $checkbox = new html_checkbox(['name' => '_attachment_reminder', 'id' => $field_id, 'value' => 1]);

                $args['blocks']['main']['options']['attachment_reminder'] = [
                    'title' => html::label($field_id, rcube::Q($this->gettext('reminderoption'))),
                    'content' => $checkbox->show($reminder ? 1 : 0),
                ];
            }

            if (!in_array('attachment_reminder_keywords', $dont_override)) {
                $field_id = 'rcmfd_attachment_reminder_keywords';
                $input = new html_inputfield([
                    'name' => '_attachment_reminder_keywords',
                    'id' => $field_id,
                    'size' => 60,
                    // the default keywords, used when the option is empty
                    'placeholder' => $this->gettext('keywords'),
                ]);

                $args['blocks']['main']['options']['attachment_reminder_keywords'] = [
                    'title' => html::label($field_id, rcube::Q($this->gettext('reminderkeywords'))),
                    'content' => $input->show(implode(', ', (array) $config->get('attachment_reminder_keywords', []))),
                ];
            }
        }

        return $args;
    }

    /**
     * 'preferences_save' hook handler
     *
     * @param array $args Hook arguments
     *
     * @return array Hook arguments
     */
    public function prefs_save($args)
    {
        if ($args['section'] == 'compose') {
            $dont_override = rcube::get_instance()->config->get('dont_override', []);
            if (!in_array('attachment_reminder', $dont_override)) {
                $args['prefs']['attachment_reminder'] = !empty($_POST['_attachment_reminder']);
            }
            if (!in_array('attachment_reminder_keywords', $dont_override)) {
                // an empty keyword would match any message
                $keywords = rcube_utils::get_input_string('_attachment_reminder_keywords', rcube_utils::INPUT_POST);
                $keywords = array_filter(array_map('trim', explode(',', $keywords)), 'strlen');
                $args['prefs']['attachment_reminder_keywords'] = array_values(array_unique($keywords));
            }
        }

        return $args;
    }
}
