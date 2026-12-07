<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class CartItemRequest
{
    public function __construct(
        public int $productId,
        public int $quantity,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            productId: (int) ($data['product_id'] ?? 0),
            quantity: (int) ($data['quantity'] ?? 0),
        );
    }
}
