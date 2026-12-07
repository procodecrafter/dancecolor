<?php

declare(strict_types=1);

namespace App\DTO;

use JsonSerializable;

final readonly class CartLineResult implements JsonSerializable
{
    public function __construct(
        public int $productId,
        public string $name,
        public int $quantity,
        public int $unitPrice,
        public int $categoryDiscountPercent,
        public int $lineSubtotal,
        public int $lineTotal,
        public int $legalEntityId,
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
            'unit_price' => $this->unitPrice,
            'category_discount_percent' => $this->categoryDiscountPercent,
            'line_subtotal' => $this->lineSubtotal,
            'line_total' => $this->lineTotal,
            'legal_entity_id' => $this->legalEntityId,
        ];
    }
}
