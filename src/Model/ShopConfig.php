<?php

declare(strict_types=1);

namespace App\Model;

final readonly class ShopConfig
{
    /**
     * @param array<string, DeliveryOption> $deliveryOptions
     * @param array<int, LegalEntity> $legalEntities
     */
    public function __construct(
        public string $currency,
        public string $timezone,
        public int $registeredCustomerDiscountPercent,
        public int $freeDeliveryAndGiftThreshold,
        public int $giftProductId,
        public array $deliveryOptions,
        public array $legalEntities,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $deliveryOptions = [];
        foreach (($data['delivery'] ?? []) as $type => $option) {
            if (is_array($option)) {
                $deliveryOptions[(string) $type] = DeliveryOption::fromArray((string) $type, $option);
            }
        }

        $legalEntities = [];
        foreach (($data['legal_entities'] ?? []) as $entity) {
            if (is_array($entity)) {
                $legalEntity = LegalEntity::fromArray($entity);
                $legalEntities[$legalEntity->id] = $legalEntity;
            }
        }

        return new self(
            currency: (string) ($data['currency'] ?? 'RUB'),
            timezone: (string) ($data['timezone'] ?? 'Europe/Moscow'),
            registeredCustomerDiscountPercent: (int) ($data['registered_customer_discount_percent'] ?? 0),
            freeDeliveryAndGiftThreshold: (int) ($data['free_delivery_and_gift_threshold'] ?? 0),
            giftProductId: (int) ($data['gift_product_id'] ?? 0),
            deliveryOptions: $deliveryOptions,
            legalEntities: $legalEntities,
        );
    }

    public function getDeliveryOption(string $type): ?DeliveryOption
    {
        return $this->deliveryOptions[$type] ?? null;
    }

    public function getLegalEntity(int $id): ?LegalEntity
    {
        return $this->legalEntities[$id] ?? null;
    }
}
