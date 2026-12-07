<?php

declare(strict_types=1);

namespace App\Model;

final readonly class LegalEntity
{
    public function __construct(
        public int $id,
        public string $name,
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
        );
    }
}
