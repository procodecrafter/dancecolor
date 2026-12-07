<?php

declare(strict_types=1);

namespace App\DTO;

use JsonSerializable;

final readonly class AppliedPromoResult implements JsonSerializable
{
    public function __construct(
        public string $code,
        public int $discountPercent,
    ) {
    }

    /**
     * @return array<string, int|string>
     */
    public function jsonSerialize(): array
    {
        return [
            'code' => $this->code,
            'discount_percent' => $this->discountPercent,
        ];
    }
}
