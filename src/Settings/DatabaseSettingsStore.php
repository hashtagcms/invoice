<?php

namespace HashtagCms\Invoice\Settings;

use HashtagCms\Invoice\Contracts\SettingsStore;
use HashtagCms\Invoice\Support\Arr;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;

final class DatabaseSettingsStore implements SettingsStore
{
    private ?bool $tableExists = null;

    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly ?string $connection,
        private readonly string $table,
    ) {
    }

    public function all(int $siteId): array
    {
        // Reading must never break invoice generation: a missing table simply means "no overrides".
        if (! $this->hasTable()) {
            return [];
        }

        $dotted = [];
        foreach ($this->connection()->table($this->table)->where('site_id', $siteId)->get(['setting_key', 'value']) as $row) {
            $dotted[$row->setting_key] = json_decode((string) $row->value, true);
        }

        return Arr::undot($dotted);
    }

    public function put(int $siteId, array $values): void
    {
        $connection = $this->connection();
        $now = now();

        $connection->transaction(function () use ($connection, $siteId, $values, $now) {
            foreach ($values as $key => $value) {
                if ($value === null) {
                    $this->forget($siteId, (string) $key);

                    continue;
                }

                $connection->table($this->table)->updateOrInsert(
                    ['site_id' => $siteId, 'setting_key' => (string) $key],
                    ['value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => $now, 'created_at' => $now]
                );
            }
        });
    }

    public function forget(int $siteId, string $key): void
    {
        $this->connection()->table($this->table)->where('site_id', $siteId)->where('setting_key', $key)->delete();
    }

    private function connection(): ConnectionInterface
    {
        return $this->db->connection($this->connection);
    }

    private function hasTable(): bool
    {
        return $this->tableExists ??= $this->connection()->getSchemaBuilder()->hasTable($this->table);
    }
}
