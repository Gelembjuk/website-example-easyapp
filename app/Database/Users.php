<?php

namespace App\Database;

/**
 * Accounts. Passwords with password_hash(). The tokens sent by email (confirm, reset) are
 * returned once and only their sha256 is kept, so a leaked database does not open accounts.
 */
class Users extends Base {
    public function get(int $id): ?array
    {
        return $this->getRow('SELECT * FROM users WHERE id=' . $this->int($id)) ?: null;
    }
    public function byEmail(string $email): ?array
    {
        return $this->getRow('SELECT * FROM users WHERE email=' . $this->string(mb_strtolower(trim($email)))) ?: null;
    }
    public function create(string $email, string $password, string $name): int
    {
        $this->executeQuery('INSERT INTO users SET email=' . $this->string(mb_strtolower(trim($email))) .
            ', password_hash=' . $this->string(password_hash($password, PASSWORD_DEFAULT)) .
            ', name=' . $this->string($name) . ', created_at=NOW()');
        return $this->lastId();
    }
    public function setPassword(int $id, string $password): void
    {
        $this->executeQuery('UPDATE users SET password_hash=' . $this->string(password_hash($password, PASSWORD_DEFAULT)) . ' WHERE id=' . $this->int($id));
    }
    public function setName(int $id, string $name): void
    {
        $this->executeQuery('UPDATE users SET name=' . $this->string($name) . ' WHERE id=' . $this->int($id));
    }
    public function setAdmin(int $id, bool $on): void
    {
        $this->executeQuery('UPDATE users SET is_admin=' . $this->yn($on) . ' WHERE id=' . $this->int($id));
    }
    public function setBlocked(int $id, bool $on): void
    {
        $this->executeQuery('UPDATE users SET blocked=' . $this->yn($on) . ' WHERE id=' . $this->int($id));
    }
    public function markConfirmed(int $id): void
    {
        $this->executeQuery('UPDATE users SET email_confirmed_at=IFNULL(email_confirmed_at, NOW()), confirm_hash=NULL WHERE id=' . $this->int($id));
    }
    public function loginOk(int $id): void
    {
        $this->executeQuery('UPDATE users SET login_failures=0, login_locked_until=NULL, last_login_at=NOW() WHERE id=' . $this->int($id));
    }
    /** One more wrong password; the fifth in a row locks the account for 15 minutes. */
    public function loginFailed(int $id): void
    {
        $this->executeQuery('UPDATE users SET login_failures=login_failures+1 WHERE id=' . $this->int($id));
        $this->executeQuery('UPDATE users SET login_failures=0, login_locked_until=DATE_ADD(NOW(), INTERVAL 15 MINUTE)
            WHERE login_failures>=5 AND id=' . $this->int($id));
    }
    /** A new confirmation token (returned once; a later one replaces it). */
    public function startConfirm(int $id): string
    {
        $token = bin2hex(random_bytes(24));
        $this->executeQuery('UPDATE users SET confirm_hash=' . $this->string(hash('sha256', $token)) . ' WHERE id=' . $this->int($id));
        return $token;
    }
    /** The account the token confirms (now confirmed), or null. */
    public function confirm(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        $u = $this->getRow('SELECT * FROM users WHERE confirm_hash=' . $this->string(hash('sha256', $token)));
        if (!$u) {
            return null;
        }
        $this->markConfirmed((int) $u['id']);
        return $this->get((int) $u['id']);
    }
    /** A new password-reset token (returned once), valid for 2 hours. */
    public function startReset(int $id): string
    {
        $token = bin2hex(random_bytes(24));
        $this->executeQuery('UPDATE users SET reset_hash=' . $this->string(hash('sha256', $token)) .
            ', reset_until=DATE_ADD(NOW(), INTERVAL 2 HOUR) WHERE id=' . $this->int($id));
        return $token;
    }
    public function byResetToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        return $this->getRow('SELECT * FROM users WHERE reset_until > NOW() AND reset_hash=' . $this->string(hash('sha256', $token))) ?: null;
    }
    public function finishReset(int $id, string $password): void
    {
        $this->setPassword($id, $password);
        $this->executeQuery('UPDATE users SET reset_hash=NULL, reset_until=NULL, login_failures=0, login_locked_until=NULL WHERE id=' . $this->int($id));
    }
    public function admins(): array
    {
        return $this->getRows("SELECT id, email, name FROM users WHERE is_admin='y' AND blocked='n'");
    }
    public function search(string $q, int $limit, int $offset): array
    {
        return $this->getRows('SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS orders FROM users u' . $this->searchWhere($q) .
            ' ORDER BY u.id DESC LIMIT ' . (int) $offset . ',' . (int) $limit);
    }
    public function countSearch(string $q): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM users u' . $this->searchWhere($q));
    }
    private function searchWhere(string $q): string
    {
        $q = trim($q);
        if ($q === '') {
            return '';
        }
        $like = $this->string('%' . addcslashes($q, '%_') . '%');
        return ' WHERE u.email LIKE ' . $like . ' OR u.name LIKE ' . $like;
    }
    public function count(): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM users');
    }
}
