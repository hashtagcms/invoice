<?php

namespace HashtagCms\Invoice\Numbering;

use DateTimeInterface;
use HashtagCms\Invoice\Contracts\SequenceStore;
use HashtagCms\Invoice\Contracts\SerialNumberGenerator;
use HashtagCms\Invoice\Data\SerialNumber;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Support\Tokens;

final class DefaultSerialNumberGenerator implements SerialNumberGenerator
{
    public function __construct(private readonly SequenceStore $store)
    {
    }

    public function next(int $siteId, string $series, DateTimeInterface $date, array $settings): SerialNumber
    {
        $sequence = $this->store->next($this->key($siteId, $series, $date, $settings), $this->start($settings));

        return $this->make($series, $sequence, $date, $settings);
    }

    public function peek(int $siteId, string $series, DateTimeInterface $date, array $settings): SerialNumber
    {
        $current = $this->store->current($this->key($siteId, $series, $date, $settings));

        return $this->make($series, max($this->start($settings), $current + 1), $date, $settings);
    }

    public function make(string $series, int $sequence, DateTimeInterface $date, array $settings): SerialNumber
    {
        $padding = max(0, (int) ($settings['sequence_padding'] ?? 0));

        $formatted = Tokens::replace((string) ($settings['format'] ?? '{prefix}{series}{delimiter}{sequence}'), [
            'prefix' => $settings['prefix'] ?? '',
            'series' => $series,
            'delimiter' => $settings['delimiter'] ?? '',
            'sequence' => str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT),
            'year' => $date->format('Y'),
            'month' => $date->format('m'),
            'day' => $date->format('d'),
        ]);

        return new SerialNumber($series, $sequence, $formatted);
    }

    public function key(int $siteId, string $series, DateTimeInterface $date, array $settings): string
    {
        $reset = (string) ($settings['reset'] ?? 'never');
        $this->assertFormatMatchesReset($reset, (string) ($settings['format'] ?? ''));

        $period = match ($reset) {
            'never' => '',
            'yearly' => ':' . $date->format('Y'),
            'monthly' => ':' . $date->format('Y-m'),
            default => throw InvalidConfigurationException::unknown('serial reset policy', $reset, ['never', 'yearly', 'monthly']),
        };

        return "site{$siteId}:{$series}{$period}";
    }

    /**
     * A counter that restarts every year/month only yields unique numbers if the number itself
     * carries the year/month; otherwise INV-00001 would be issued again.
     */
    private function assertFormatMatchesReset(string $reset, string $format): void
    {
        $missing = match ($reset) {
            'yearly' => array_filter(['{year}'], fn ($t) => ! str_contains($format, $t)),
            'monthly' => array_filter(['{year}', '{month}'], fn ($t) => ! str_contains($format, $t)),
            default => [],
        };

        if ($missing !== []) {
            throw InvalidConfigurationException::invalid(
                'serial.format',
                "with serial.reset '{$reset}' the format must contain " . implode(' and ', $missing) . ', otherwise invoice numbers repeat in every new period'
            );
        }
    }

    private function start(array $settings): int
    {
        return max(1, (int) ($settings['sequence_start'] ?? 1));
    }
}
