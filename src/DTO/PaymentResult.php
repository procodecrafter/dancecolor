<?php

declare(strict_types=1);

namespace App\DTO;

use JsonSerializable;

final readonly class PaymentResult implements JsonSerializable
{
    public function __construct(
        public int $legalEntityId,
        public string $name,
        public int $amount,
    ) {
    }

    /**
     * @return array<string, int|string>
     */
    public function jsonSerialize(): array
    {
        return [
            'legal_entity_id' => $this->legalEntityId,
            'name' => $this->name,
            'amount' => $this->amount,
        ];
    }
}
