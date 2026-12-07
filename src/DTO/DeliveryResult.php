<?php

declare(strict_types=1);

namespace App\DTO;

use JsonSerializable;

final readonly class DeliveryResult implements JsonSerializable
{
    public function __construct(
        public string $type,
        public string $label,
        public int $originalPrice,
        public int $price,
        public bool $isFree,
    ) {
    }

    /**
     * @return array<string, bool|int|string>
     */
    public function jsonSerialize(): array
    {
        return [
            'type' => $this->type,
            'label' => $this->label,
            'original_price' => $this->originalPrice,
            'price' => $this->price,
            'is_free' => $this->isFree,
        ];
    }
}
