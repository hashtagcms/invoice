<?php

namespace HashtagCms\Invoice\Numbering;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use HashtagCms\Invoice\Contracts\SequenceStore;
use HashtagCms\Invoice\Contracts\SerialNumberGenerator;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Models\InvoiceRecord;
use HashtagCms\Invoice\Settings\InvoiceSettings;
use Illuminate\Support\Facades\Schema;

/**
 * Read and safely adjust the invoice counters (admin "Invoice Numbering").
 */
final class SequenceAdmin
{
    public function __construct(
        private readonly SerialNumberGenerator $generator,
        private readonly SequenceStore $store,
        private readonly InvoiceSettings $settings,
    ) {
    }

    /**
     * One row per distinct counter of the site: every profile's series plus series found in stored invoices.
     *
     * @return array<int, array{series: string, key: string, current: int, next: string, recorded_max: int}>
     */
    public function rows(int $siteId, ?DateTimeInterface $date = null): array
    {
        $date ??= CarbonImmutable::now();
        $rows = [];

        foreach ($this->seriesSettings($siteId) as $serial) {
            $series = (string) $serial['series'];
            $key = $this->generator->key($siteId, $series, $date, $serial);
            if (isset($rows[$key])) {
                continue;
            }

            $rows[$key] = [
                'series' => $series,
                'key' => $key,
                'current' => $this->store->current($key),
                'next' => $this->generator->peek($siteId, $series, $date, $serial)->formatted,
                'recorded_max' => $this->recordedMax($siteId, $series, $serial, $date),
            ];
        }

        return array_values($rows);
    }

    /**
     * Set the counter to `$value` (the last number issued; the next invoice is value + 1).
     * Refuses to go below a number already recorded for the period, which would issue duplicates.
     */
    public function setCounter(int $siteId, string $series, int $value, ?DateTimeInterface $date = null): void
    {
        if ($value < 0) {
            throw new InvoiceException('The counter cannot be negative.');
        }

        $date ??= CarbonImmutable::now();

        foreach ($this->seriesSettings($siteId) as $serial) {
            if ((string) $serial['series'] !== $series) {
                continue;
            }

            $max = $this->recordedMax($siteId, $series, $serial, $date);
            if ($value < $max) {
                throw new InvoiceException("The counter cannot be lower than {$max}, the highest number already recorded for '{$series}'.");
            }

            $this->store->reset($this->generator->key($siteId, $series, $date, $serial), $value);

            return;
        }

        throw new InvoiceException("Unknown series '{$series}'.");
    }

    /**
     * @return array<int, array<string, mixed>> `serial` settings, one per profile plus one per recorded series
     */
    private function seriesSettings(int $siteId): array
    {
        $result = [];

        $profiles = array_keys((array) config('hashtagcms-invoice.profiles', []));
        $default = (string) config('hashtagcms-invoice.default_profile', 'invoice');
        if (! in_array($default, $profiles, true)) {
            $profiles[] = $default;
        }

        foreach ($profiles as $profile) {
            $serial = (array) ($this->settings->resolve($profile, $siteId)['serial'] ?? []);
            if (! empty($serial['series'])) {
                $result[(string) $serial['series']] = $serial;
            }
        }

        $base = (array) ($this->settings->forSite($siteId)['serial'] ?? []);
        foreach ($this->recordedSeries($siteId) as $series) {
            $result[$series] ??= ['series' => $series] + $base;
        }

        return array_values($result);
    }

    /** @return array<int, string> */
    private function recordedSeries(int $siteId): array
    {
        if (! $this->hasRecords()) {
            return [];
        }

        return InvoiceRecord::withTrashed()->where('site_id', $siteId)->distinct()->pluck('series')->map(fn ($s) => (string) $s)->all();
    }

    /**
     * @param array<string, mixed> $serial
     */
    private function recordedMax(int $siteId, string $series, array $serial, DateTimeInterface $date): int
    {
        if (! $this->hasRecords()) {
            return 0;
        }

        $query = InvoiceRecord::withTrashed()->where('site_id', $siteId)->where('series', $series);
        $day = CarbonImmutable::instance($date);

        match ((string) ($serial['reset'] ?? 'never')) {
            'yearly' => $query->whereBetween('issued_at', [$day->startOfYear()->toDateString(), $day->endOfYear()->toDateString()]),
            'monthly' => $query->whereBetween('issued_at', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()]),
            default => null,
        };

        return (int) $query->max('sequence');
    }

    private function hasRecords(): bool
    {
        $model = new InvoiceRecord();

        return Schema::connection($model->getConnectionName())->hasTable($model->getTable());
    }
}
