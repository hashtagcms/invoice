<?php

namespace HashtagCms\Invoice\Tests\Unit;

use Carbon\CarbonImmutable;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Numbering\DefaultSerialNumberGenerator;
use HashtagCms\Invoice\Numbering\SequenceStoreFactory;
use HashtagCms\Invoice\Numbering\Stores\ArraySequenceStore;
use HashtagCms\Invoice\Numbering\Stores\CacheSequenceStore;
use HashtagCms\Invoice\Numbering\Stores\DatabaseSequenceStore;
use HashtagCms\Invoice\Tests\TestCase;
use Illuminate\Support\Facades\Schema;

class NumberingTest extends TestCase
{
    private function settings(array $override = []): array
    {
        return array_merge([
            'format' => '{prefix}{series}{delimiter}{sequence}',
            'prefix' => '',
            'series' => 'INV',
            'delimiter' => '-',
            'sequence_start' => 1,
            'sequence_padding' => 5,
            'reset' => 'never',
        ], $override);
    }

    private function date(string $date = '2026-03-15'): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    public function test_generator_formats_and_counts(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());

        $first = $generator->next(1, 'INV', $this->date(), $this->settings());
        $second = $generator->next(1, 'INV', $this->date(), $this->settings());

        $this->assertSame('INV-00001', $first->formatted);
        $this->assertSame(1, $first->sequence);
        $this->assertSame('INV', $first->series);
        $this->assertSame('INV-00002', (string) $second);
    }

    public function test_peek_does_not_consume(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());

        $this->assertSame('INV-00001', $generator->peek(1, 'INV', $this->date(), $this->settings())->formatted);
        $this->assertSame('INV-00001', $generator->peek(1, 'INV', $this->date(), $this->settings())->formatted);
        $generator->next(1, 'INV', $this->date(), $this->settings());
        $this->assertSame('INV-00002', $generator->peek(1, 'INV', $this->date(), $this->settings())->formatted);
    }

    public function test_all_format_tokens(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());
        $settings = $this->settings(['format' => '{prefix}/{series}{delimiter}{year}{month}{day}{delimiter}{sequence}', 'prefix' => 'ACME', 'sequence_padding' => 3]);

        $this->assertSame('ACME/INV-20260315-001', $generator->next(1, 'INV', $this->date(), $settings)->formatted);
    }

    public function test_padding_zero_and_overflow(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());

        $this->assertSame('INV-1', $generator->make('INV', 1, $this->date(), $this->settings(['sequence_padding' => 0]))->formatted);
        $this->assertSame('INV-123456', $generator->make('INV', 123456, $this->date(), $this->settings())->formatted);
    }

    public function test_sequence_start(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());
        $settings = $this->settings(['sequence_start' => 1000]);

        $this->assertSame('INV-01000', $generator->peek(1, 'INV', $this->date(), $settings)->formatted);
        $this->assertSame('INV-01000', $generator->next(1, 'INV', $this->date(), $settings)->formatted);
        $this->assertSame('INV-01001', $generator->next(1, 'INV', $this->date(), $settings)->formatted);
    }

    public function test_series_and_sites_have_separate_counters(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());

        $generator->next(1, 'INV', $this->date(), $this->settings());
        $generator->next(1, 'INV', $this->date(), $this->settings());

        $this->assertSame('INV-00001', $generator->next(2, 'INV', $this->date(), $this->settings())->formatted);
        $this->assertSame('QTN-00001', $generator->next(1, 'QTN', $this->date(), $this->settings())->formatted);
        $this->assertSame('INV-00003', $generator->next(1, 'INV', $this->date(), $this->settings())->formatted);
    }

    public function test_reset_policies_change_the_counter_key(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());

        $never = $this->settings(['reset' => 'never']);
        $yearly = $this->settings(['reset' => 'yearly', 'format' => '{series}{delimiter}{year}{delimiter}{sequence}']);
        $monthly = $this->settings(['reset' => 'monthly', 'format' => '{series}{delimiter}{year}{month}{delimiter}{sequence}']);

        $this->assertSame('site1:INV', $generator->key(1, 'INV', $this->date('2026-03-15'), $never));
        $this->assertSame('site1:INV', $generator->key(1, 'INV', $this->date('2027-01-01'), $never));
        $this->assertSame('site1:INV:2026', $generator->key(1, 'INV', $this->date('2026-12-31'), $yearly));
        $this->assertSame('site1:INV:2027', $generator->key(1, 'INV', $this->date('2027-01-01'), $yearly));
        $this->assertSame('site2:INV:2026-03', $generator->key(2, 'INV', $this->date('2026-03-31'), $monthly));

        $this->assertSame('INV-2026-00001', $generator->next(1, 'INV', $this->date('2026-12-31'), $yearly)->formatted);
        $this->assertSame('INV-2026-00002', $generator->next(1, 'INV', $this->date('2026-12-31'), $yearly)->formatted);
        $this->assertSame('INV-2027-00001', $generator->next(1, 'INV', $this->date('2027-01-01'), $yearly)->formatted);
    }

    public function test_a_restarting_counter_needs_the_period_in_the_number(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());

        foreach ([
            ['yearly', '{series}{delimiter}{sequence}'],
            ['monthly', '{series}{delimiter}{year}{delimiter}{sequence}'],
            ['monthly', '{series}{delimiter}{month}{delimiter}{sequence}'],
        ] as [$reset, $format]) {
            try {
                $generator->next(1, 'INV', $this->date(), $this->settings(['reset' => $reset, 'format' => $format]));
                $this->fail("Expected '{$format}' with '{$reset}' to be refused");
            } catch (InvalidConfigurationException $e) {
                $this->assertStringContainsString('repeat', $e->getMessage());
            }
        }
    }

    public function test_unknown_reset_policy_is_rejected(): void
    {
        $generator = new DefaultSerialNumberGenerator(new ArraySequenceStore());

        $this->expectException(InvalidConfigurationException::class);
        $generator->key(1, 'INV', $this->date(), $this->settings(['reset' => 'hourly']));
    }

    public function test_array_store(): void
    {
        $store = new ArraySequenceStore();

        $this->assertSame(0, $store->current('a'));
        $this->assertSame(1, $store->next('a'));
        $this->assertSame(2, $store->next('a'));
        $this->assertSame(2, $store->current('a'));
        $store->reset('a', 10);
        $this->assertSame(11, $store->next('a'));
        $this->assertSame(500, $store->next('fresh', 500));
        $store->reset('low', 0);
        $this->assertSame(500, $store->next('low', 500)); // never below the configured start
    }

    public function test_cache_store(): void
    {
        $this->app['config']->set('cache.default', 'array');
        $store = new CacheSequenceStore($this->app->make('cache'), null, 'test:');

        $this->assertSame(0, $store->current('a'));
        $this->assertSame(1, $store->next('a'));
        $this->assertSame(2, $store->next('a'));
        $this->assertSame(2, $store->current('a'));
        $store->reset('a', 40);
        $this->assertSame(41, $store->next('a'));
        $this->assertSame(100, $store->next('b', 100));
        $this->assertSame(101, $store->next('b', 100));
    }

    public function test_database_store(): void
    {
        $store = new DatabaseSequenceStore($this->app->make('db'), null, 'invoice_sequences');

        $this->assertSame(0, $store->current('a'));
        $this->assertSame(1, $store->next('a'));
        $this->assertSame(2, $store->next('a'));
        $this->assertSame(2, $store->current('a'));
        $this->assertSame(1, $store->next('b'));

        $store->reset('a', 40);
        $this->assertSame(40, $store->current('a'));
        $this->assertSame(41, $store->next('a'));

        $store->reset('fresh', 5);
        $this->assertSame(6, $store->next('fresh'));

        $this->assertSame(1000, $store->next('c', 1000));
        $this->assertSame(1001, $store->next('c', 1000));
    }

    public function test_two_store_instances_share_one_counter(): void
    {
        $a = new DatabaseSequenceStore($this->app->make('db'), null, 'invoice_sequences');
        $b = new DatabaseSequenceStore($this->app->make('db'), null, 'invoice_sequences');

        $numbers = [$a->next('x'), $b->next('x'), $a->next('x'), $b->next('x')];

        $this->assertSame([1, 2, 3, 4], $numbers);
    }

    public function test_database_store_never_repeats_a_number(): void
    {
        $store = new DatabaseSequenceStore($this->app->make('db'), null, 'invoice_sequences');

        $numbers = [];
        for ($i = 0; $i < 200; $i++) {
            $numbers[] = $store->next('many');
        }

        $this->assertSame(range(1, 200), $numbers);
    }

    public function test_database_store_explains_a_missing_table(): void
    {
        Schema::drop('invoice_sequences');
        $store = new DatabaseSequenceStore($this->app->make('db'), null, 'invoice_sequences');

        $this->expectException(InvoiceException::class);
        $this->expectExceptionMessage('php artisan migrate');
        $store->next('a');
    }

    public function test_factory_builds_each_store(): void
    {
        $config = (array) config('hashtagcms-invoice');

        foreach (['database' => DatabaseSequenceStore::class, 'cache' => CacheSequenceStore::class, 'array' => ArraySequenceStore::class] as $name => $class) {
            $config['serial']['store'] = $name;
            $this->assertInstanceOf($class, SequenceStoreFactory::make($this->app, $config));
        }
    }

    public function test_factory_rejects_unknown_store_and_bad_custom_class(): void
    {
        $config = (array) config('hashtagcms-invoice');

        $config['serial']['store'] = 'redis-cluster';
        try {
            SequenceStoreFactory::make($this->app, $config);
            $this->fail('Expected an exception');
        } catch (InvalidConfigurationException $e) {
            $this->assertStringContainsString('redis-cluster', $e->getMessage());
        }

        $config['serial']['store'] = 'custom';
        $config['serial']['stores']['custom'] = ['class' => \stdClass::class];
        $this->expectException(InvalidConfigurationException::class);
        SequenceStoreFactory::make($this->app, $config);
    }

    public function test_factory_accepts_a_custom_store_class(): void
    {
        $config = (array) config('hashtagcms-invoice');
        $config['serial']['store'] = 'custom';
        $config['serial']['stores']['custom'] = ['class' => ArraySequenceStore::class];

        $this->assertInstanceOf(ArraySequenceStore::class, SequenceStoreFactory::make($this->app, $config));
    }
}
