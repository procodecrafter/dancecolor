<?php

declare(strict_types=1);

namespace App\DTO;

final readonly class CartCalculationRequest
{
    /**
     * @param CartItemRequest[] $items
     */
    public function __construct(
        public array $items,
        public bool $customerIsRegistered,
        public ?string $promoCode,
        public string $deliveryType,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $items = [];
        foreach (($data['items'] ?? []) as $item) {
            if (is_array($item)) {
                $items[] = CartItemRequest::fromArray($item);
            }
        }

        $customer = $data['customer'] ?? [];
        $isRegistered = is_array($customer) ? (bool) ($customer['is_registered'] ?? false) : false;

        $promoCode = $data['promo_code'] ?? null;
        if ($promoCode !== null) {
            $promoCode = trim((string) $promoCode);
            if ($promoCode === '') {
                $promoCode = null;
            }
        }

        $deliveryType = (string) ($data['delivery_type'] ?? 'standard');

        return new self(
            items: $items,
            customerIsRegistered: $isRegistered,
            promoCode: $promoCode,
            deliveryType: $deliveryType,
        );
    }
}
