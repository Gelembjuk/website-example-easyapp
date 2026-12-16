<?php

namespace App\Database;

/** What came through the contact form. */
class Messages extends Base {
    public function get(int $id): ?array
    {
        return $this->getRow('SELECT * FROM messages WHERE id=' . $this->int($id)) ?: null;
    }
    public function create(string $name, string $email, string $subject, string $body, string $ip): int
    {
        $this->executeQuery('INSERT INTO messages SET name=' . $this->string($name) . ', email=' . $this->string($email) .
            ', subject=' . $this->string($subject) . ', body=' . $this->string($body) . ', ip=' . $this->string($ip) . ', created_at=NOW()');
        return $this->lastId();
    }
    /** How many messages this address sent in the last hour (the form takes 5). */
    public function recentFrom(string $ip): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM messages WHERE ip=' . $this->string($ip) . ' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    }
    public function all(int $limit, int $offset): array
    {
        return $this->getRows('SELECT * FROM messages ORDER BY (read_at IS NULL) DESC, id DESC LIMIT ' . (int) $offset . ',' . (int) $limit);
    }
    public function countAll(): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM messages');
    }
    public function unread(): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM messages WHERE read_at IS NULL');
    }
    public function markRead(int $id): void
    {
        $this->executeQuery('UPDATE messages SET read_at=NOW() WHERE read_at IS NULL AND id=' . $this->int($id));
    }
    public function delete(int $id): void
    {
        $this->executeQuery('DELETE FROM messages WHERE id=' . $this->int($id));
    }
    /** Read messages older than a year go (cli.php cleanup); the privacy page promises it. */
    public function deleteOldRead(): int
    {
        $n = (int) $this->getValue('SELECT COUNT(*) FROM messages WHERE read_at IS NOT NULL AND created_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)');
        $this->executeQuery('DELETE FROM messages WHERE read_at IS NOT NULL AND created_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)');
        return $n;
    }
}
