<?php

declare(strict_types=1);

namespace App\Model;

final readonly class DeliveryOption
{
    public function __construct(
        public string $type,
        public int $price,
        public string $label,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(string $type, array $data): self
    {
        return new self(
            type: $type,
            price: (int) $data['price'],
            label: (string) $data['label'],
        );
    }
}
