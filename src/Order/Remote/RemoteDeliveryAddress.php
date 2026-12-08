<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order\Remote;

/**
 * Anschrift des Endkunden. Gute Verpackung schickt keine Anrede.
 */
final readonly class RemoteDeliveryAddress
{
    public function __construct(
        public ?string $company,
        public string $firstName,
        public string $lastName,
        public string $street,
        public ?string $additional,
        public string $zipcode,
        public string $city,
        public string $countryIso,
        public ?string $phone,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            self::optional($data, 'company'),
            (string) ($data['firstName'] ?? ''),
            (string) ($data['lastName'] ?? ''),
            (string) ($data['street'] ?? ''),
            self::optional($data, 'additional'),
            (string) ($data['zipcode'] ?? ''),
            (string) ($data['city'] ?? ''),
            strtoupper((string) ($data['countryIso'] ?? '')),
            self::optional($data, 'phone'),
        );
    }

    /**
     * @param array<mixed> $data
     */
    private static function optional(array $data, string $key): ?string
    {
        return isset($data[$key]) ? (string) $data[$key] : null;
    }
}
