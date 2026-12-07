<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\AppliedPromoResult;
use App\DTO\CartCalculationRequest;
use App\DTO\CartCalculationResponse;
use App\DTO\CartItemRequest;
use App\DTO\CartLineResult;
use App\DTO\DeliveryResult;
use App\DTO\GiftLineResult;
use App\DTO\PaymentResult;
use App\Exception\ValidationException;
use App\Model\Product;
use App\Repository\ConfigRepository;
use App\Repository\ProductRepository;

final readonly class CartCalculator
{
    public function __construct(
        private ProductRepository $productRepository,
        private ConfigRepository $configRepository,
        private CategoryDiscountResolver $categoryDiscountResolver,
        private PromoCodeResolver $promoCodeResolver,
    ) {
    }

    public function calculate(CartCalculationRequest $request): CartCalculationResponse
    {
        $this->validateRequest($request);

        $config = $this->configRepository->get();
        $registeredPercent = $request->customerIsRegistered ? $config->registeredCustomerDiscountPercent : 0;

        $lineIntermediates = [];
        $goodsAfterRegistered = 0;
        $subtotalBeforeDiscounts = 0;

        foreach ($request->items as $item) {
            $product = $this->getProduct($item);
            $categoryDiscountPercent = $this->categoryDiscountResolver->resolveMaxDiscountPercent($product->categoryIds);
            $lineSubtotal = $product->price * $item->quantity;
            $afterCategory = $this->applyPercentDiscount($lineSubtotal, $categoryDiscountPercent);
            $afterRegistered = $this->applyPercentDiscount($afterCategory, $registeredPercent);

            $lineIntermediates[] = [
                'product' => $product,
                'quantity' => $item->quantity,
                'category_discount_percent' => $categoryDiscountPercent,
                'line_subtotal' => $lineSubtotal,
                'after_registered' => $afterRegistered,
            ];

            $subtotalBeforeDiscounts += $lineSubtotal;
            $goodsAfterRegistered += $afterRegistered;
        }

        $promo = null;
        $promoResult = null;
        $promoPercent = 0;
        if ($request->promoCode !== null) {
            $promo = $this->promoCodeResolver->resolve($request->promoCode, $goodsAfterRegistered);
            $promoPercent = $promo->discountPercent;
            $promoResult = new AppliedPromoResult($promo->code, $promo->discountPercent);
        }

        $lines = [];
        $subtotal = 0;
        foreach ($lineIntermediates as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $lineTotal = $this->applyPercentDiscount((int) $line['after_registered'], $promoPercent);

            $lines[] = new CartLineResult(
                productId: $product->id,
                name: $product->name,
                quantity: (int) $line['quantity'],
                unitPrice: $product->price,
                categoryDiscountPercent: (int) $line['category_discount_percent'],
                lineSubtotal: (int) $line['line_subtotal'],
                lineTotal: $lineTotal,
                legalEntityId: $product->legalEntityId,
            );

            $subtotal += $lineTotal;
        }

        $delivery = $this->resolveDelivery($request->deliveryType, $subtotal);
        $gift = $this->resolveGift($subtotal);
        $payments = $this->buildPayments($lines, $delivery);
        $total = $subtotal + $delivery->price;

        return new CartCalculationResponse(
            items: $lines,
            gift: $gift,
            registeredDiscountPercent: $registeredPercent,
            promoCode: $promoResult,
            subtotalBeforeDiscounts: $subtotalBeforeDiscounts,
            subtotal: $subtotal,
            delivery: $delivery,
            total: $total,
            payments: $payments,
        );
    }

    private function validateRequest(CartCalculationRequest $request): void
    {
        if ($request->items === []) {
            throw new ValidationException('Cart must contain at least one item.', ['items' => 'empty']);
        }

        $seenProductIds = [];
        foreach ($request->items as $index => $item) {
            if (!$item instanceof CartItemRequest) {
                throw new ValidationException('Each cart item must be an object.', ['index' => $index]);
            }

            if ($item->productId <= 0) {
                throw new ValidationException('Product ID must be a positive integer.', [
                    'index' => $index,
                    'product_id' => $item->productId,
                ]);
            }

            if ($item->quantity <= 0) {
                throw new ValidationException('Quantity must be a positive integer.', [
                    'index' => $index,
                    'product_id' => $item->productId,
                    'quantity' => $item->quantity,
                ]);
            }

            if (isset($seenProductIds[$item->productId])) {
                throw new ValidationException('Duplicate product in cart. Merge quantities into one line.', [
                    'product_id' => $item->productId,
                ], 'DUPLICATE_PRODUCT');
            }
            $seenProductIds[$item->productId] = true;
        }
    }

    private function getProduct(CartItemRequest $item): Product
    {
        $product = $this->productRepository->findById($item->productId);
        if ($product === null) {
            throw new ValidationException(
                sprintf('Product with id %d was not found.', $item->productId),
                ['product_id' => $item->productId],
                'PRODUCT_NOT_FOUND',
            );
        }

        return $product;
    }

    private function applyPercentDiscount(int $amount, int $percent): int
    {
        if ($percent <= 0 || $amount <= 0) {
            return $amount;
        }

        if ($percent >= 100) {
            return 0;
        }

        $discounted = $amount * (100 - $percent) / 100;

        return (int) round($discounted, 0, PHP_ROUND_HALF_UP);
    }

    private function resolveDelivery(string $deliveryType, int $subtotal): DeliveryResult
    {
        $config = $this->configRepository->get();
        $deliveryOption = $config->getDeliveryOption($deliveryType);

        if ($deliveryOption === null) {
            throw new ValidationException(
                sprintf('Delivery type "%s" is not supported.', $deliveryType),
                ['delivery_type' => $deliveryType, 'supported_types' => array_keys($config->deliveryOptions)],
                'INVALID_DELIVERY_TYPE',
            );
        }

        $isFree = $deliveryType !== 'express' && $subtotal >= $config->freeDeliveryAndGiftThreshold;
        $price = $isFree ? 0 : $deliveryOption->price;

        return new DeliveryResult(
            type: $deliveryOption->type,
            label: $deliveryOption->label,
            originalPrice: $deliveryOption->price,
            price: $price,
            isFree: $isFree,
        );
    }

    private function resolveGift(int $subtotal): ?GiftLineResult
    {
        $config = $this->configRepository->get();
        if ($subtotal < $config->freeDeliveryAndGiftThreshold) {
            return null;
        }

        $giftProduct = $this->productRepository->findById($config->giftProductId);
        if ($giftProduct === null) {
            return null;
        }

        return new GiftLineResult(
            productId: $giftProduct->id,
            name: $giftProduct->name,
            quantity: 1,
        );
    }

    /**
     * @param CartLineResult[] $lines
     * @return PaymentResult[]
     */
    private function buildPayments(array $lines, DeliveryResult $delivery): array
    {
        $config = $this->configRepository->get();
        $amountsByLegalEntity = [];

        foreach ($lines as $line) {
            $amountsByLegalEntity[$line->legalEntityId] = ($amountsByLegalEntity[$line->legalEntityId] ?? 0) + $line->lineTotal;
        }

        // Delivery is charged to the first legal entity (shop's default seller) by business rule.
        $deliveryLegalEntityId = 1;
        if ($delivery->price > 0) {
            $amountsByLegalEntity[$deliveryLegalEntityId] = ($amountsByLegalEntity[$deliveryLegalEntityId] ?? 0) + $delivery->price;
        }

        $payments = [];
        foreach ($amountsByLegalEntity as $legalEntityId => $amount) {
            if ($amount <= 0) {
                continue;
            }

            $legalEntity = $config->getLegalEntity((int) $legalEntityId);
            $payments[] = new PaymentResult(
                legalEntityId: (int) $legalEntityId,
                name: $legalEntity?->name ?? ('Юрлицо #' . $legalEntityId),
                amount: $amount,
            );
        }

        usort($payments, static fn (PaymentResult $a, PaymentResult $b): int => $a->legalEntityId <=> $b->legalEntityId);

        return $payments;
    }
}
