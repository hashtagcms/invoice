<?php

namespace HashtagCms\Invoice\Data;

final class SerialNumber
{
    public function __construct(
        public readonly string $series,
        public readonly int $sequence,
        public readonly string $formatted,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['series'], (int) $data['sequence'], (string) $data['formatted']);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['series' => $this->series, 'sequence' => $this->sequence, 'formatted' => $this->formatted];
    }

    public function __toString(): string
    {
        return $this->formatted;
    }
}
