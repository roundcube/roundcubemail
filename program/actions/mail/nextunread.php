<?php

/*
 +-----------------------------------------------------------------------+
 | This file is part of the Roundcube Webmail client                     |
 |                                                                       |
 | Copyright (C) The Roundcube Dev Team                                  |
 |                                                                       |
 | Licensed under the GNU General Public License version 3 or            |
 | any later version with exceptions for skins & plugins.                |
 | See the README file for a full license statement.                     |
 |                                                                       |
 | PURPOSE:                                                              |
 |   Open the next unread message, in the current or another folder      |
 +-----------------------------------------------------------------------+
*/

class rcmail_action_mail_nextunread extends rcmail_action_mail_index
{
    protected static $mode = self::MODE_AJAX;

    /**
     * Request handler.
     *
     * @param array $args Arguments from the previous step(s)
     */
    #[\Override]
    public function run($args = [])
    {
        $rcmail = rcmail::get_instance();
        $storage = $rcmail->storage;

        $folder = rcube_utils::get_input_string('_mbox', rcube_utils::INPUT_GPC);
        $uid = rcube_utils::get_input_string('_uid', rcube_utils::INPUT_GPC);

        if (!strlen($folder)) {
            $folder = $storage->get_folder();
        }

        $target = self::next_unread_message($folder, $uid);

        if (!empty($target)) {
            $rcmail->output->command('nextunread_goto', $target[0], $target[1]);
        }

        $rcmail->output->send();
    }

    /**
     * Find the next unread message.
     *
     * The current folder is searched first. If it contains no unread message,
     * the folders following the current one in the folders list are checked,
     * starting over from the top of the list when the end is reached.
     *
     * @param string $folder Current folder name
     * @param string $uid    UID of the message currently displayed
     *
     * @return ?array Folder name and UID of the found message
     */
    protected static function next_unread_message($folder, $uid)
    {
        if ($message = self::next_unread_in_folder($folder, $uid)) {
            return $message;
        }

        $rcmail = rcmail::get_instance();
        $storage = $rcmail->storage;

        // The folders in the order they're listed in the folders tree
        $folders = $storage->list_folders_subscribed('', '*', 'mail');
        $skipped = self::skipped_folders();

        // Start with the folders following the current one
        if (($pos = array_search($folder, $folders, true)) !== false) {
            $folders = array_merge(array_slice($folders, $pos + 1), array_slice($folders, 0, $pos));
        }

        foreach ($folders as $mbox) {
            if ($mbox === $folder || in_array($mbox, $skipped, true)) {
                continue;
            }

            // Skip folders without unread messages
            if (!$storage->count($mbox, 'UNSEEN', true)) {
                continue;
            }

            if ($message = self::next_unread_in_folder($mbox, null)) {
                return $message;
            }
        }

        return null;
    }

    /**
     * Find the next unread message in the given folder.
     *
     * Messages are walked in the list order, starting after the given message
     * and wrapping around at the end of the list.
     *
     * @param string      $folder Folder name
     * @param string|null $uid    UID of the current message, null to start from the top
     *
     * @return ?array Folder name and UID of the found message
     */
    protected static function next_unread_in_folder($folder, $uid)
    {
        /** @var rcube_imap $storage */
        $storage = rcmail::get_instance()->storage;

        // UIDs of unread messages
        $unread = array_flip(array_map('strval', $storage->search_once($folder, 'UNSEEN')->get()));

        if (empty($unread)) {
            return null;
        }

        // Message list order, not limited to the search result and to the threading mode
        $index = $storage->index_direct($folder, self::sort_column(), self::sort_order());
        $uids = $index->get();
        $count = count($uids);

        if (!$count) {
            return null;
        }

        $pos = strlen((string) $uid) ? array_search((string) $uid, $uids, true) : false;
        $pos = $pos === false ? -1 : $pos;

        for ($i = 0; $i < $count; $i++) {
            $pos = ($pos + 1) % $count;
            $msg = $uids[$pos];

            // Skip the message we're coming from
            if ($msg !== (string) $uid && isset($unread[$msg])) {
                return [$folder, $msg];
            }
        }

        return null;
    }

    /**
     * Returns names of the folders to be ignored when looking for unread messages.
     *
     * @return array List of folder names
     */
    protected static function skipped_folders()
    {
        $config = rcmail::get_instance()->config;

        $folders = ['drafts_mbox', 'sent_mbox', 'trash_mbox', 'junk_mbox'];

        foreach ($folders as $i => $option) {
            $folders[$i] = $config->get($option);
        }

        return array_merge(array_filter($folders), (array) $config->get('nextunread_skip_folders'));
    }
}
