<?php

/*
 +-----------------------------------------------------------------------+
 | This file is part of the Roundcube Webmail client                     |
 |                                                                       |
 | Copyright (C) The Roundcube Dev Team                                  |
 | Copyright (C) Kolab Systems AG                                        |
 |                                                                       |
 | Licensed under the GNU General Public License version 3 or            |
 | any later version with exceptions for skins & plugins.                |
 | See the README file for a full license statement.                     |
 |                                                                       |
 | PURPOSE:                                                              |
 |   Provide database supported session management                       |
 +-----------------------------------------------------------------------+
 | Author: Thomas Bruederli <roundcube@gmail.com>                        |
 | Author: Aleksander Machniak <alec@alec.pl>                            |
 | Author: Cor Bosman <cor@roundcu.be>                                   |
 +-----------------------------------------------------------------------+
*/

/**
 * Class to provide database session storage
 */
class rcube_session_db extends rcube_session
{
    private const MAX_WRITE_ATTEMPTS = 8;

    /** @var rcube_db Database handler */
    private $db;

    /** @var string Session table name (quoted) */
    private $table_name;

    /**
     * Object constructor
     *
     * @param rcube_config $config Configuration
     */
    public function __construct($config)
    {
        parent::__construct($config);

        // get db instance
        $this->db = rcube::get_instance()->get_dbh();

        // session table name
        $this->table_name = $this->db->table_name('session', true);

        // register sessions handler
        $this->register_session_handler();

        // register db gc handler
        $this->register_gc_handler([$this, 'gc_db']);
    }

    /**
     * Opens the session
     *
     * @param string $save_path    Session save path
     * @param string $session_name Session name
     *
     * @return bool True on success, False on failure
     */
    #[\Override]
    public function open($save_path, $session_name)
    {
        return true;
    }

    /**
     * Close the session
     *
     * @return bool True on success, False on failure
     */
    #[\Override]
    public function close()
    {
        return true;
    }

    /**
     * Destroy the session
     *
     * @param string $key Session identifier
     *
     * @return bool True on success, False on failure
     */
    #[\Override]
    public function destroy($key)
    {
        if ($key) {
            $this->db->query("DELETE FROM {$this->table_name} WHERE `sess_id` = ?", $key);
        }

        return true;
    }

    /**
     * Read session data from database
     *
     * @param string $key Session identifier
     *
     * @return string Session vars (serialized string)
     */
    #[\Override]
    protected function load($key)
    {
        if ($this->lifetime) {
            $expire_time = $this->db->now();
            $expire_check = "CASE WHEN `expires_at` < {$expire_time} THEN 1 ELSE 0 END AS expired";
        }

        $sql = 'SELECT `vars`, `ip`, `expires_at`, ' . $this->db->now() . ' AS ts'
            . (isset($expire_check) ? ", {$expire_check}" : '')
            . " FROM {$this->table_name} WHERE `sess_id` = ?";
        if (!$this->db->query($sql, $key)) {
            return '';
        }

        $sql_arr = $this->db->fetch_assoc();

        // A replica may not have received a new session or its latest expiry yet.
        if ((!$sql_arr || !empty($sql_arr['expired'])) && $this->db->can_retry_on_primary('session')) {
            $this->db->db_connect('w', true);
            if ($this->db->is_error()) {
                $this->nowrite = true;
                return '';
            }

            $this->db->set_table_dsn('session', 'w');
            $sql_arr = $this->db->fetch_assoc($this->db->query($sql, $key));
        }

        // A concurrent request may have extended the session since the SELECT.
        if (!empty($sql_arr['expired'])) {
            $result = $this->db->query("DELETE FROM {$this->table_name}"
                . " WHERE `sess_id` = ? AND `expires_at` < {$expire_time}", $key);
            if (!$result || $this->db->affected_rows($result)) {
                return '';
            }

            $sql_arr = $this->db->fetch_assoc($this->db->query($sql, $key));
        }

        if ($sql_arr && empty($sql_arr['expired'])) {
            $time_diff = time() - strtotime($sql_arr['ts']);

            $this->expires_at = strtotime($sql_arr['expires_at']) + $time_diff; // local (PHP) time
            $this->ip = $sql_arr['ip'];
            $this->vars = base64_decode($sql_arr['vars']);
            $this->key = $key;

            $this->db->reset();

            return !empty($this->vars) ? (string) $this->vars : '';
        }

        return '';
    }

    /**
     * Session id validation handler. Keeps the session id if the database
     * can't be read (e.g. it's down), so the session isn't lost.
     *
     * @param string $key Session identifier
     *
     * @return bool True if the session exists or can't be checked, False otherwise
     */
    #[\Override]
    public function validateId($key): bool
    {
        return parent::validateId($key) || $this->db->is_error();
    }

    /**
     * Insert new data into db session store
     *
     * @param string $key  Session identifier
     * @param string $vars Serialized data string
     *
     * @return bool True on success, False on failure
     */
    #[\Override]
    protected function save($key, $vars)
    {
        if ($this->ignore_write) {
            return true;
        }

        $expires_at_str = $this->db->now($this->lifetime);

        $this->db->query("INSERT INTO {$this->table_name}"
            . ' (`sess_id`, `vars`, `ip`, `expires_at`)'
            . " VALUES (?, ?, ?, {$expires_at_str})",
            $key, base64_encode($vars), (string) $this->ip
        );

        return true;
    }

    #[\Override]
    protected function get_cache($key)
    {
        // Compare the write with the snapshot this request actually read, even for slow requests.
        if ($this->supports_concurrent_update()
            && $key === $this->key && $this->vars !== null) {
            return $this->vars;
        }

        return parent::get_cache($key);
    }

    /**
     * Update session data
     *
     * @param string $key     Session identifier
     * @param string $newvars New session data string
     * @param string $oldvars Old session data string
     *
     * @return bool True on success, False on failure
     */
    #[\Override]
    protected function update($key, $newvars, $oldvars)
    {
        $expires_at_str = $this->db->now($this->lifetime);
        $ts = microtime(true);

        // if new and old data are not the same, update data
        // else update expire timestamp only when certain conditions are met
        if ($newvars !== $oldvars) {
            if ($this->supports_concurrent_update()) {
                return $this->update_concurrent($key, $newvars, $oldvars, $expires_at_str);
            }

            $this->db->query("UPDATE {$this->table_name} "
                . "SET `expires_at` = {$expires_at_str}, `vars` = ? WHERE `sess_id` = ?",
                base64_encode($newvars), $key);
        } elseif ($this->expires_at - $ts < $this->lifetime / 2) {
            $this->db->query("UPDATE {$this->table_name} SET `expires_at` = {$expires_at_str}"
                . ' WHERE `sess_id` = ?', $key);
        }

        return true;
    }

    private function supports_concurrent_update(): bool
    {
        return !$this->db->is_replicated() && in_array($this->db->db_provider, ['mysql', 'sqlite'], true);
    }

    private function update_concurrent(string $key, string $newvars, string $oldvars, string $expires): bool
    {
        // MySQL's default collation is case insensitive even for base64 session data.
        $column = $this->db->db_provider === 'mysql' ? 'BINARY `vars`' : '`vars`';
        $expected = $oldvars;
        $desired = $newvars;
        for ($attempt = 0; $attempt < self::MAX_WRITE_ATTEMPTS; ++$attempt) {
            $result = $this->db->query("UPDATE {$this->table_name} SET `expires_at` = {$expires}, `vars` = ?"
                . " WHERE `sess_id` = ? AND {$column} = ? AND `expires_at` >= " . $this->db->now(),
                base64_encode($desired), $key, base64_encode($expected));
            if (!$result) {
                return false;
            }
            if ($this->db->affected_rows($result) === 1) {
                return true;
            }

            $result = $this->db->query("SELECT `vars` FROM {$this->table_name} WHERE `sess_id` = ?"
                . ' AND `expires_at` >= ' . $this->db->now(), $key);
            if (!$result) {
                return false;
            }
            $row = $this->db->fetch_assoc($result);
            if (!$row) {
                return true; // A closed or expired session must stay closed.
            }

            $expected = base64_decode($row['vars'], true);
            if ($expected === false) {
                return false;
            }
            $current = $this->unserialize($expected);
            $original ??= $this->unserialize($oldvars);
            $edited ??= $this->unserialize($newvars);
            if (!is_array($current) || !is_array($original) || !is_array($edited)) {
                return false;
            }

            // Keep independent changes from other requests. Never reintroduce a retired editor.
            $current = array_diff_key($current, array_diff_key($original, $edited));
            foreach ($edited as $name => $value) {
                if (array_key_exists($name, $original)) {
                    if (serialize($value) === serialize($original[$name]) || !array_key_exists($name, $current)) {
                        continue;
                    }
                }
                $current[$name] = $value;
            }
            $desired = $this->serialize($current);
            if ($desired === $expected) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clean up db sessions.
     */
    public function gc_db()
    {
        // just clean all old sessions when this GC is called
        $this->db->query('DELETE FROM ' . $this->db->table_name('session')
            . ' WHERE `expires_at` < ' . $this->db->now());

        $this->log('Session GC (DB): removed expired records; rows = '
            . intval($this->db->affected_rows()));
    }
}
