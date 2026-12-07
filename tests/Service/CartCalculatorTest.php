<?php

declare(strict_types=1);

namespace Tests\Service;

use App\DTO\CartCalculationRequest;
use App\Exception\ValidationException;
use App\Repository\CategoryRepository;
use App\Repository\ConfigRepository;
use App\Repository\ProductRepository;
use App\Repository\PromoCodeRepository;
use App\Service\CartCalculator;
use App\Service\CategoryDiscountResolver;
use App\Service\Clock\ClockInterface;
use App\Service\PromoCodeResolver;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;

final class CartCalculatorTest extends TestCase
{
    public function testCalculatesCartWithCategoryDiscountRegistrationPromoAndSplit(): void
    {
        $calculator = $this->makeCalculator();

        $response = $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [
                ['product_id' => 1, 'quantity' => 2], // Whey 3500, cat2 10% active
                ['product_id' => 4, 'quantity' => 1], // T-shirt 1500, cat5->cat4 promo not active in Dec
            ],
            'customer' => ['is_registered' => true],
            'promo_code' => 'WELCOME10',
            'delivery_type' => 'standard',
        ]));

        self::assertCount(2, $response->items);

        $whey = $response->items[0];
        self::assertSame(1, $whey->productId);
        self::assertSame(10, $whey->categoryDiscountPercent);
        self::assertSame(7000, $whey->lineSubtotal);
        // 7000 -> 10% category = 6300 -> 5% reg = 5985 -> 10% promo = 5387
        self::assertSame(5387, $whey->lineTotal);

        $tshirt = $response->items[1];
        self::assertSame(0, $tshirt->categoryDiscountPercent);
        self::assertSame(1500, $tshirt->lineSubtotal);
        // 1500 -> 5% reg = 1425 -> 10% promo = 1283 (round half up)
        self::assertSame(1283, $tshirt->lineTotal);

        self::assertSame(8500, $response->subtotalBeforeDiscounts);
        self::assertSame(6670, $response->subtotal);
        self::assertSame(5, $response->registeredDiscountPercent);
        self::assertSame('WELCOME10', $response->promoCode?->code);
        self::assertSame(10, $response->promoCode?->discountPercent);

        // Threshold reached (>=5000): standard delivery free, gift added.
        self::assertTrue($response->delivery->isFree);
        self::assertSame(0, $response->delivery->price);
        self::assertSame(300, $response->delivery->originalPrice);
        self::assertNotNull($response->gift);
        self::assertSame(10, $response->gift->productId);

        self::assertSame(6670, $response->total);
        self::assertCount(2, $response->payments);
        self::assertSame(1, $response->payments[0]->legalEntityId);
        self::assertSame(5387, $response->payments[0]->amount); // LE1 only whey
        self::assertSame(2, $response->payments[1]->legalEntityId);
        self::assertSame(1283, $response->payments[1]->amount); // LE2 only tshirt
    }

    public function testExpressDeliveryIsNeverFreeEvenWhenThresholdReached(): void
    {
        $calculator = $this->makeCalculator();

        $response = $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 1, 'quantity' => 2]],
            'customer' => ['is_registered' => false],
            'delivery_type' => 'express',
        ]));

        // 7000, cat 10% => 6300, subtotal >= 5000 but express stays paid
        self::assertSame(6300, $response->subtotal);
        self::assertFalse($response->delivery->isFree);
        self::assertSame(700, $response->delivery->price);
        self::assertSame(7000, $response->total);
        self::assertNotNull($response->gift);
        self::assertSame(1, $response->payments[0]->legalEntityId);
        self::assertSame(7000, $response->payments[0]->amount); // 6300 goods + 700 delivery
    }

    public function testNoGiftAndNoFreeDeliveryBelowThreshold(): void
    {
        $calculator = $this->makeCalculator();

        $response = $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 3, 'quantity' => 2]], // Vitamin C 900*2 = 1800
            'customer' => ['is_registered' => false],
            'delivery_type' => 'standard',
        ]));

        self::assertSame(1800, $response->subtotal);
        self::assertNull($response->gift);
        self::assertFalse($response->delivery->isFree);
        self::assertSame(300, $response->delivery->price);
        self::assertSame(2100, $response->total);
    }

    public function testPromoMinOrderAmountIsCheckedBeforePromoApplied(): void
    {
        $calculator = $this->makeCalculator();

        // MIN5000 requires 5000. Product 1 qty 1: 3500, cat 10% => 3150, reg 5% => 2993 (< 5000)
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('minimum order amount');

        $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 1, 'quantity' => 1]],
            'customer' => ['is_registered' => true],
            'promo_code' => 'MIN5000',
            'delivery_type' => 'standard',
        ]));
    }

    public function testPromoIsRejectedWhenExpired(): void
    {
        $calculator = $this->makeCalculator();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('not active');

        $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 1, 'quantity' => 1]],
            'customer' => ['is_registered' => false],
            'promo_code' => 'EXPIRED5',
            'delivery_type' => 'standard',
        ]));
    }

    public function testUnknownPromoCodeIsRejected(): void
    {
        $calculator = $this->makeCalculator();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('was not found');

        $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 1, 'quantity' => 1]],
            'customer' => ['is_registered' => false],
            'promo_code' => 'NOPE',
            'delivery_type' => 'standard',
        ]));
    }

    public function testUnknownProductIsRejected(): void
    {
        $calculator = $this->makeCalculator();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Product with id 999');

        $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 999, 'quantity' => 1]],
            'delivery_type' => 'standard',
        ]));
    }

    public function testEmptyCartIsRejected(): void
    {
        $calculator = $this->makeCalculator();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at least one item');

        $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [],
            'delivery_type' => 'standard',
        ]));
    }

    public function testInvalidDeliveryTypeIsRejected(): void
    {
        $calculator = $this->makeCalculator();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Delivery type');

        $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 1, 'quantity' => 1]],
            'delivery_type' => 'drone',
        ]));
    }

    public function testDuplicateProductIsRejected(): void
    {
        $calculator = $this->makeCalculator();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Duplicate product');

        $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [
                ['product_id' => 1, 'quantity' => 1],
                ['product_id' => 1, 'quantity' => 2],
            ],
            'delivery_type' => 'standard',
        ]));
    }

    public function testHiddenCategoryPromoDoesNotApply(): void
    {
        $calculator = $this->makeCalculator();

        $response = $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 6, 'quantity' => 1]], // shaker in category 7 under hidden category 6
            'customer' => ['is_registered' => false],
            'delivery_type' => 'standard',
        ]));

        self::assertSame(0, $response->items[0]->categoryDiscountPercent);
        self::assertSame(800, $response->items[0]->lineTotal);
    }

    public function testProductInMultipleCategoriesUsesMaxDiscount(): void
    {
        $calculator = $this->makeCalculatorWithData(
            categories: [
                ['id' => 1, 'name' => 'A', 'parent_id' => null, 'is_hidden' => false, 'discount_percent' => 10, 'discount_starts_at' => '2026-12-01', 'discount_ends_at' => '2026-12-31'],
                ['id' => 2, 'name' => 'B', 'parent_id' => null, 'is_hidden' => false, 'discount_percent' => 20, 'discount_starts_at' => '2026-12-01', 'discount_ends_at' => '2026-12-31'],
            ],
            products: [
                ['id' => 1, 'name' => 'Test', 'price' => 1000, 'category_ids' => [1, 2], 'legal_entity_id' => 1],
            ],
            promoCodes: [],
            config: $this->defaultConfig(),
        );

        $response = $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 1, 'quantity' => 1]],
            'customer' => ['is_registered' => false],
            'delivery_type' => 'standard',
        ]));

        self::assertSame(20, $response->items[0]->categoryDiscountPercent);
        self::assertSame(800, $response->items[0]->lineTotal);
    }

    public function testRoundingIsAppliedPerLinePerDiscountStep(): void
    {
        $calculator = $this->makeCalculatorWithData(
            categories: [
                ['id' => 1, 'name' => 'A', 'parent_id' => null, 'is_hidden' => false, 'discount_percent' => 10, 'discount_starts_at' => '2026-12-01', 'discount_ends_at' => '2026-12-31'],
            ],
            products: [
                ['id' => 1, 'name' => 'Odd price', 'price' => 333, 'category_ids' => [1], 'legal_entity_id' => 1],
            ],
            promoCodes: [
                ['code' => 'P10', 'discount_percent' => 10, 'starts_at' => '2026-01-01', 'ends_at' => '2026-12-31', 'min_order_amount' => null],
            ],
            config: $this->defaultConfig(),
        );

        $response = $calculator->calculate(CartCalculationRequest::fromArray([
            'items' => [['product_id' => 1, 'quantity' => 1]],
            'customer' => ['is_registered' => true],
            'promo_code' => 'P10',
            'delivery_type' => 'standard',
        ]));

        // 333 -> 10% cat = 299.7 => 300; 5% reg = 285; 10% promo = 256.5 => 257
        self::assertSame(333, $response->items[0]->lineSubtotal);
        self::assertSame(257, $response->items[0]->lineTotal);
    }

    private function makeCalculator(string $now = '2026-12-07 12:00:00'): CartCalculator
    {
        $dataDir = dirname(__DIR__, 2) . '/data';
        $clock = FrozenClock::at($now);

        return new CartCalculator(
            new ProductRepository($dataDir),
            new ConfigRepository($dataDir),
            new CategoryDiscountResolver(new CategoryRepository($dataDir), $clock),
            new PromoCodeResolver(new PromoCodeRepository($dataDir), $clock),
        );
    }

    /**
     * @param array<int, array<string, mixed>> $categories
     * @param array<int, array<string, mixed>> $products
     * @param array<int, array<string, mixed>> $promoCodes
     * @param array<string, mixed> $config
     */
    private function makeCalculatorWithData(array $categories, array $products, array $promoCodes, array $config, string $now = '2026-12-07 12:00:00'): CartCalculator
    {
        $dir = sys_get_temp_dir() . '/cart-calc-' . uniqid('', true);
        mkdir($dir, 0777, true);

        file_put_contents($dir . '/categories.json', json_encode($categories, JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/products.json', json_encode($products, JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/promo_codes.json', json_encode($promoCodes, JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/config.json', json_encode($config, JSON_UNESCAPED_UNICODE));

        $clock = FrozenClock::at($now);

        return new CartCalculator(
            new ProductRepository($dir),
            new ConfigRepository($dir),
            new CategoryDiscountResolver(new CategoryRepository($dir), $clock),
            new PromoCodeResolver(new PromoCodeRepository($dir), $clock),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultConfig(): array
    {
        return [
            'currency' => 'RUB',
            'timezone' => 'Europe/Moscow',
            'registered_customer_discount_percent' => 5,
            'free_delivery_and_gift_threshold' => 5000,
            'gift_product_id' => 99,
            'delivery' => [
                'standard' => ['price' => 300, 'label' => 'Стандартная доставка'],
                'express' => ['price' => 700, 'label' => 'Экспресс-доставка'],
            ],
            'legal_entities' => [
                ['id' => 1, 'name' => 'ООО «СпортПит»'],
                ['id' => 2, 'name' => 'ИП «МерчСтиль»'],
            ],
        ];
    }
}
