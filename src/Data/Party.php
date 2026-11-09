<?php

namespace HashtagCms\Invoice\Data;

use HashtagCms\Invoice\Contracts\PartyContract;

class Party implements PartyContract
{
    /** @var array<int, string> */
    protected array $address;

    /**
     * @param array<int, string>|string|null $address lines, or a string split on new lines
     * @param array<string, string> $customFields
     */
    public function __construct(
        protected ?string $name = null,
        array|string|null $address = null,
        protected ?string $email = null,
        protected ?string $phone = null,
        protected ?string $taxId = null,
        protected array $customFields = [],
    ) {
        $this->address = self::lines($address);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static
    {
        return new static(
            $data['name'] ?? null,
            $data['address'] ?? null,
            $data['email'] ?? null,
            $data['phone'] ?? null,
            $data['tax_id'] ?? ($data['taxId'] ?? null),
            (array) ($data['custom_fields'] ?? ($data['customFields'] ?? [])),
        );
    }

    /** Accepts a party object or an array. */
    public static function from(PartyContract|array $party): PartyContract
    {
        return $party instanceof PartyContract ? $party : static::fromArray($party);
    }

    public function name(): ?string
    {
        return $this->name;
    }

    public function address(): array
    {
        return $this->address;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function phone(): ?string
    {
        return $this->phone;
    }

    public function taxId(): ?string
    {
        return $this->taxId;
    }

    public function customFields(): array
    {
        return $this->customFields;
    }

    /** @return array<string, mixed> */
    public static function export(PartyContract $party): array
    {
        return [
            'name' => $party->name(),
            'address' => $party->address(),
            'email' => $party->email(),
            'phone' => $party->phone(),
            'tax_id' => $party->taxId(),
            'custom_fields' => $party->customFields(),
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return self::export($this);
    }

    /** @return array<int, string> */
    private static function lines(array|string|null $address): array
    {
        if ($address === null) {
            return [];
        }
        if (is_string($address)) {
            $address = preg_split('/\R/u', $address) ?: [];
        }

        return array_values(array_filter(
            array_map(fn ($line) => trim((string) $line), $address),
            fn (string $line) => $line !== ''
        ));
    }
}
