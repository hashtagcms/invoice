<?php

namespace HashtagCms\Invoice\Numbering\Stores;

use HashtagCms\Invoice\Contracts\SequenceStore;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;

/**
 * Counters in a table, incremented under a row lock inside a transaction, so two
 * concurrent requests can never receive the same number.
 */
final class DatabaseSequenceStore implements SequenceStore
{
    private ?bool $tableExists = null;

    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly ?string $connection,
        private readonly string $table,
    ) {
    }

    public function next(string $key, int $start = 1): int
    {
        $this->assertTable();
        $connection = $this->connection();

        return (int) $connection->transaction(function () use ($connection, $key, $start): int {
            $now = now();

            // Make sure the row exists (no error if another request just created it) ...
            $connection->table($this->table)->insertOrIgnore([
                'counter_key' => $key,
                'counter' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // ... then lock it, bump it and release at commit.
            $row = $connection->table($this->table)->where('counter_key', $key)->lockForUpdate()->first();
            $new = max($start, (int) $row->counter + 1);

            $connection->table($this->table)->where('counter_key', $key)->update([
                'counter' => $new,
                'updated_at' => $now,
            ]);

            return $new;
        });
    }

    public function current(string $key): int
    {
        $this->assertTable();

        return (int) ($this->connection()->table($this->table)->where('counter_key', $key)->value('counter') ?? 0);
    }

    public function reset(string $key, int $value = 0): void
    {
        $this->assertTable();
        $now = now();

        $this->connection()->table($this->table)->updateOrInsert(
            ['counter_key' => $key],
            ['counter' => $value, 'updated_at' => $now, 'created_at' => $now]
        );
    }

    private function connection(): ConnectionInterface
    {
        return $this->db->connection($this->connection);
    }

    private function assertTable(): void
    {
        $this->tableExists ??= $this->connection()->getSchemaBuilder()->hasTable($this->table);

        if (! $this->tableExists) {
            throw InvoiceException::tableMissing($this->table);
        }
    }
}
