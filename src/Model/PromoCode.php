<?php

declare(strict_types=1);

namespace App\Model;

final readonly class PromoCode
{
    public function __construct(
        public string $code,
        public int $discountPercent,
        public string $startsAt,
        public string $endsAt,
        public ?int $minOrderAmount,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $minOrderAmount = $data['min_order_amount'] ?? null;

        return new self(
            code: (string) $data['code'],
            discountPercent: (int) $data['discount_percent'],
            startsAt: (string) $data['starts_at'],
            endsAt: (string) $data['ends_at'],
            minOrderAmount: $minOrderAmount !== null ? (int) $minOrderAmount : null,
        );
    }
}
