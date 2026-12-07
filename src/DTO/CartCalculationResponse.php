<?php

declare(strict_types=1);

namespace App\DTO;

use JsonSerializable;

final readonly class CartCalculationResponse implements JsonSerializable
{
    /**
     * @param CartLineResult[] $items
     * @param PaymentResult[] $payments
     */
    public function __construct(
        public array $items,
        public ?GiftLineResult $gift,
        public int $registeredDiscountPercent,
        public ?AppliedPromoResult $promoCode,
        public int $subtotalBeforeDiscounts,
        public int $subtotal,
        public DeliveryResult $delivery,
        public int $total,
        public array $payments,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'items' => $this->items,
            'gift' => $this->gift,
            'discounts' => [
                'registered_customer_percent' => $this->registeredDiscountPercent,
                'promo_code' => $this->promoCode,
            ],
            'subtotal_before_discounts' => $this->subtotalBeforeDiscounts,
            'subtotal' => $this->subtotal,
            'delivery' => $this->delivery,
            'total' => $this->total,
            'payments' => $this->payments,
        ];
    }
}
