<?php

declare(strict_types=1);

namespace App\DTO;

use JsonSerializable;

final readonly class GiftLineResult implements JsonSerializable
{
    public function __construct(
        public int $productId,
        public string $name,
        public int $quantity,
    ) {
    }

    /**
     * @return array<string, int|string>
     */
    public function jsonSerialize(): array
    {
        return [
            'product_id' => $this->productId,
            'name' => $this->name,
            'quantity' => $this->quantity,
        ];
    }
}
