<?php

namespace App\Database;

/**
 * One class per table (or a few close tables). Rows are plain arrays.
 *
 * SQL is written by hand. Every value goes through $this->string() / $this->int() /
 * nullableString() / date(): nothing typed by a visitor is ever put into SQL as it is.
 * Column and table names are never taken from input.
 */
class Base extends \Gelembjuk\DB\Base {
    use \App\Handlers\HandlerTrait;

    protected static $engine = null;

    public function __construct(\App\Context $context)
    {
        $this->withContext($context);
        $this->prepareEngine();
        $this->config = $context;
        $this->tableprefix = $this->dbobject->getTablePrefix();
    }
    protected function prepareEngine()
    {
        if (self::$engine !== null) {
            $this->dbobject = self::$engine;
            return;
        }
        $this->dbobject = new \Gelembjuk\DB\MySQLi($this->context->config->getDatabaseSettings());
        self::$engine = $this->dbobject;
    }
    /** NULL for an empty value, else the quoted string. */
    protected function nullableString(?string $s): string
    {
        return ($s === null || $s === '') ? 'NULL' : $this->string($s);
    }
    /** A 'Y-m-d H:i:s' (or 'Y-m-d') value, quoted, or NULL when $d is not a date. */
    protected function datetime(?string $d): string
    {
        if ($d === null || trim($d) === '' || strtotime($d) === false) {
            return 'NULL';
        }
        return $this->string(date('Y-m-d H:i:s', strtotime($d)));
    }
    protected function yn(bool $on): string
    {
        return $on ? "'y'" : "'n'";
    }
    public function lastId(): int
    {
        return (int) $this->getLastInsertedId();
    }
    /** A list of ids for IN (...), always at least one value. */
    protected function ids(array $ids): string
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        return $ids ? implode(',', $ids) : '0';
    }
    public function begin(): void
    {
        $this->executeQuery('START TRANSACTION');
    }
    public function commit(): void
    {
        $this->executeQuery('COMMIT');
    }
    public function rollback(): void
    {
        $this->executeQuery('ROLLBACK');
    }
    /**
     * A slug that no other row of $table has: "morning-mug", then "morning-mug-2" ...
     * $table is always a literal from the calling class, never input.
     */
    public function uniqueSlug(string $table, string $wanted, int $exceptId = 0): string
    {
        $base = \App\Handlers\Present::slug($wanted) ?: 'item';
        $slug = $base;
        for ($n = 2; $this->getValue('SELECT COUNT(*) FROM `' . $table . '` WHERE slug=' . $this->string($slug) . ' AND id<>' . $this->int($exceptId)); $n++) {
            $slug = $base . '-' . $n;
        }
        return $slug;
    }
}
