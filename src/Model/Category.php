<?php

declare(strict_types=1);

namespace App\Model;

final readonly class Category
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $parentId,
        public bool $isHidden,
        public ?int $discountPercent,
        public ?string $discountStartsAt,
        public ?string $discountEndsAt,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $discountPercent = $data['discount_percent'] ?? null;

        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            parentId: isset($data['parent_id']) ? (int) $data['parent_id'] : null,
            isHidden: (bool) ($data['is_hidden'] ?? false),
            discountPercent: $discountPercent !== null ? (int) $discountPercent : null,
            discountStartsAt: isset($data['discount_starts_at']) ? (string) $data['discount_starts_at'] : null,
            discountEndsAt: isset($data['discount_ends_at']) ? (string) $data['discount_ends_at'] : null,
        );
    }
}
