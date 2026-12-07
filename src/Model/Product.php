<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Product
{
    /**
     * @param int[] $categoryIds
     */
    public function __construct(
        public int $id,
        public string $name,
        public int $price,
        public array $categoryIds,
        public int $legalEntityId,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            price: (int) $data['price'],
            categoryIds: array_map('intval', $data['category_ids'] ?? []),
            legalEntityId: (int) $data['legal_entity_id'],
        );
    }
}
