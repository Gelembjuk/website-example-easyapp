<?php

namespace App\Database;

/**
 * Orders and their lines. Money in cents. The order keeps its own copy of every product's name,
 * SKU and price, so editing or deleting a product never changes an order.
 *
 * A customer reaches their order by the secret link /order/{token}/ from the email (only the
 * token's sha256 is kept) or, when signed in, from /me/.
 *
 * Status: pending → paid → processing → shipped → completed, or cancelled.
 * Business rules (stock, emails, which change is allowed) are in Handlers\Shop, not here.
 */
class Orders extends Base {
    public const STATUSES = ['pending' => 'Awaiting payment', 'paid' => 'Paid', 'processing' => 'Processing',
        'shipped' => 'Shipped', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    public function get(int $id): ?array
    {
        return $this->getRow('SELECT * FROM orders WHERE id=' . $this->int($id)) ?: null;
    }
    public function byToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $token)) {
            return null;
        }
        return $this->getRow('SELECT * FROM orders WHERE token_hash=' . $this->string(hash('sha256', $token))) ?: null;
    }
    public function bySession(string $session): ?array
    {
        return $session === '' ? null : ($this->getRow('SELECT * FROM orders WHERE stripe_session=' . $this->string($session)) ?: null);
    }
    public function items(int $orderId): array
    {
        return $this->getRows('SELECT * FROM order_items WHERE order_id=' . $this->int($orderId) . ' ORDER BY id');
    }
    /**
     * A new order with its lines; returns [id, token]. Call inside the transaction that locked the
     * products. $o: user_id, email, name, phone, address, city, postcode, country, note, payment,
     * subtotal, shipping, total, currency. $lines: [product_id, name, sku, unit_price, qty].
     */
    public function create(array $o, array $lines): array
    {
        $token = bin2hex(random_bytes(20));
        $this->executeQuery('INSERT INTO orders SET token_hash=' . $this->string(hash('sha256', $token)) .
            ', user_id=' . ($o['user_id'] ? $this->int($o['user_id']) : 'NULL') .
            ', email=' . $this->string($o['email']) . ', name=' . $this->string($o['name']) . ', phone=' . $this->string($o['phone']) .
            ', address=' . $this->string($o['address']) . ', city=' . $this->string($o['city']) . ', postcode=' . $this->string($o['postcode']) .
            ', country=' . $this->string($o['country']) . ', note=' . $this->string($o['note']) . ', payment=' . $this->string($o['payment']) .
            ', subtotal=' . $this->int($o['subtotal']) . ', shipping=' . $this->int($o['shipping']) . ', total=' . $this->int($o['total']) .
            ', currency=' . $this->string($o['currency']) . ', created_at=NOW(), updated_at=NOW()');
        $id = $this->lastId();
        // A short number to quote in emails and bank transfers: 1001, 1002 ...
        $this->executeQuery("UPDATE orders SET number=CONCAT('', id+1000) WHERE id=" . $this->int($id));
        foreach ($lines as $l) {
            $this->executeQuery('INSERT INTO order_items SET order_id=' . $this->int($id) . ', product_id=' . $this->int($l['product_id']) .
                ', name=' . $this->string($l['name']) . ', sku=' . $this->string($l['sku']) . ', unit_price=' . $this->int($l['unit_price']) .
                ', qty=' . $this->int($l['qty']) . ', line_total=' . $this->int($l['unit_price'] * $l['qty']));
        }
        return [$id, $token];
    }
    public function setSession(int $id, string $session): void
    {
        $this->executeQuery('UPDATE orders SET stripe_session=' . $this->string($session) . ' WHERE id=' . $this->int($id));
    }
    /** pending → paid. True only for the call that made the change (Stripe's webhook and the return page may race). */
    public function markPaid(int $id, string $paymentRef): bool
    {
        $this->executeQuery("UPDATE orders SET status='paid', paid_at=NOW(), updated_at=NOW(), stripe_payment=" . $this->string($paymentRef) .
            " WHERE status='pending' AND id=" . $this->int($id));
        return $this->changedRows() === 1;
    }
    /** Changes the status only from $from (so two admins or a webhook cannot both act on one order). True when it changed. */
    public function setStatus(int $id, string $from, string $to): bool
    {
        if (!isset(self::STATUSES[$to])) {
            return false;
        }
        $this->executeQuery('UPDATE orders SET status=' . $this->string($to) . ', updated_at=NOW()' . ($to === 'paid' ? ', paid_at=IFNULL(paid_at, NOW())' : '') .
            ' WHERE status=' . $this->string($from) . ' AND id=' . $this->int($id));
        return $this->changedRows() === 1;
    }
    /** How many rows the last UPDATE changed: 0 when another request got there first. */
    private function changedRows(): int
    {
        return (int) $this->getValue('SELECT ROW_COUNT()');
    }
    public function setAdminNote(int $id, string $note): void
    {
        $this->executeQuery('UPDATE orders SET admin_note=' . $this->string($note) . ' WHERE id=' . $this->int($id));
    }
    public function ofUser(int $userId): array
    {
        return $this->getRows('SELECT o.*, (SELECT SUM(qty) FROM order_items i WHERE i.order_id=o.id) AS pieces FROM orders o WHERE o.user_id=' .
            $this->int($userId) . ' ORDER BY o.id DESC');
    }
    /** The admin's list; $status '' = all, $q searches number, name and email. */
    public function all(string $status, string $q, int $limit, int $offset): array
    {
        return $this->getRows('SELECT o.* FROM orders o' . $this->where($status, $q) . ' ORDER BY o.id DESC LIMIT ' . (int) $offset . ',' . (int) $limit);
    }
    public function countAll(string $status, string $q): int
    {
        return (int) $this->getValue('SELECT COUNT(*) FROM orders o' . $this->where($status, $q));
    }
    private function where(string $status, string $q): string
    {
        $w = [];
        if (isset(self::STATUSES[$status])) {
            $w[] = 'o.status=' . $this->string($status);
        }
        if (trim($q) !== '') {
            $like = $this->string('%' . addcslashes(trim($q), '%_') . '%');
            $w[] = '(o.number LIKE ' . $like . ' OR o.name LIKE ' . $like . ' OR o.email LIKE ' . $like . ')';
        }
        return $w ? ' WHERE ' . implode(' AND ', $w) : '';
    }
    /** status => count */
    public function countByStatus(): array
    {
        return array_column($this->getRows('SELECT status, COUNT(*) AS n FROM orders GROUP BY status'), 'n', 'status');
    }
    /** Money taken in the last $days days (paid and later states). */
    public function revenue(int $days): int
    {
        return (int) $this->getValue("SELECT IFNULL(SUM(total), 0) FROM orders WHERE status IN ('paid','processing','shipped','completed') AND paid_at > DATE_SUB(NOW(), INTERVAL " . (int) $days . ' DAY)');
    }
    /** Card orders nobody paid for within $hours: the stock they hold goes back (cli.php cleanup). */
    public function staleCardOrders(int $hours): array
    {
        return $this->getRows("SELECT * FROM orders WHERE status='pending' AND payment='card' AND created_at < DATE_SUB(NOW(), INTERVAL " . (int) $hours . ' HOUR)');
    }
}
