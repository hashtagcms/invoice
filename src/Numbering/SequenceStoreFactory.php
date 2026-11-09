<?php

namespace HashtagCms\Invoice\Numbering;

use HashtagCms\Invoice\Contracts\SequenceStore;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Numbering\Stores\ArraySequenceStore;
use HashtagCms\Invoice\Numbering\Stores\CacheSequenceStore;
use HashtagCms\Invoice\Numbering\Stores\DatabaseSequenceStore;
use Illuminate\Contracts\Container\Container;

final class SequenceStoreFactory
{
    /**
     * @param array<string, mixed> $config the whole package config
     */
    public static function make(Container $app, array $config): SequenceStore
    {
        $serial = (array) ($config['serial'] ?? []);
        $name = (string) ($serial['store'] ?? 'database');
        $definition = (array) (($serial['stores'] ?? [])[$name] ?? []);

        if (isset($definition['class'])) {
            $store = $app->make($definition['class']);
            if (! $store instanceof SequenceStore) {
                throw InvalidConfigurationException::invalid("serial.stores.{$name}.class", 'must implement ' . SequenceStore::class);
            }

            return $store;
        }

        return match ($name) {
            'database' => new DatabaseSequenceStore(
                $app->make('db'),
                $config['database']['connection'] ?? null,
                (string) ($config['database']['tables']['sequences'] ?? 'invoice_sequences'),
            ),
            'cache' => new CacheSequenceStore(
                $app->make('cache'),
                $definition['store'] ?? null,
                (string) ($definition['prefix'] ?? 'hashtagcms-invoice:seq:'),
            ),
            'array' => new ArraySequenceStore(),
            default => throw InvalidConfigurationException::unknown('sequence store', $name, ['database', 'cache', 'array']),
        };
    }
}
