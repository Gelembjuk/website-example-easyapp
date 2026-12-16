<?php

namespace App;

/**
 * A PHP session that starts only for someone who already has one or when something is written
 * to it: a visitor who only reads pages gets no cookie.
 */
class LazySession extends \Gelembjuk\EasyApp\Session\StandardSession {
    public function get(string $key)
    {
        if (!$this->exists()) {
            return null;
        }
        return parent::get($key);
    }
    public function delete(string $key)
    {
        if ($this->exists()) {
            parent::delete($key);
        }
    }
    public function destroy()
    {
        if ($this->exists()) {
            parent::destroy();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/']);
        }
    }
    private function exists(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE || isset($_COOKIE[session_name()]);
    }
}
