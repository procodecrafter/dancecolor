<?php

declare(strict_types=1);

namespace Tests\Service;

use App\Repository\CategoryRepository;
use App\Service\CategoryDiscountResolver;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;

final class CategoryDiscountResolverTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/cart-calc-' . uniqid('', true);
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $files = glob($this->tempDir . '/*') ?: [];
        foreach ($files as $file) {
            unlink($file);
        }
        if (is_dir($this->tempDir)) {
            rmdir($this->tempDir);
        }
    }

    public function testReturnsZeroWhenProductHasNoCategories(): void
    {
        $resolver = $this->makeResolver([], '2026-12-07 12:00:00');

        self::assertSame(0, $resolver->resolveMaxDiscountPercent([]));
    }

    public function testReturnsDirectCategoryDiscountWhenActive(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 10, startsAt: '2026-12-01', endsAt: '2026-12-31'),
        ], '2026-12-07 12:00:00');

        self::assertSame(10, $resolver->resolveMaxDiscountPercent([1]));
    }

    public function testReturnsZeroWhenDiscountIsOutsideDateRange(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 10, startsAt: '2026-12-01', endsAt: '2026-12-31'),
        ], '2026-11-30 23:59:59');

        self::assertSame(0, $resolver->resolveMaxDiscountPercent([1]));
    }

    public function testDateBoundariesAreInclusive(): void
    {
        $categories = [
            $this->category(id: 1, parentId: null, discountPercent: 10, startsAt: '2026-12-01', endsAt: '2026-12-31'),
        ];

        self::assertSame(10, $this->makeResolver($categories, '2026-12-01 00:00:00')->resolveMaxDiscountPercent([1]));
        self::assertSame(10, $this->makeResolver($categories, '2026-12-31 23:59:59')->resolveMaxDiscountPercent([1]));
        self::assertSame(0, $this->makeResolver($categories, '2027-01-01 00:00:00')->resolveMaxDiscountPercent([1]));
    }

    public function testUsesMoscowDateForBoundary(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 10, startsAt: '2026-12-07', endsAt: '2026-12-07'),
        ], '2026-12-06 22:00:00', 'UTC'); // 2026-12-07 01:00:00 in Moscow

        self::assertSame(10, $resolver->resolveMaxDiscountPercent([1]));
    }

    public function testInheritsDiscountFromParentCategory(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 20, startsAt: '2026-06-01', endsAt: '2026-06-30'),
            $this->category(id: 2, parentId: 1, discountPercent: null),
        ], '2026-06-15 12:00:00');

        self::assertSame(20, $resolver->resolveMaxDiscountPercent([2]));
    }

    public function testPicksMaxDiscountFromMultipleCategoryBranches(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 10, startsAt: '2026-12-01', endsAt: '2026-12-31'),
            $this->category(id: 2, parentId: null, discountPercent: 15, startsAt: '2026-12-01', endsAt: '2026-12-31'),
            $this->category(id: 3, parentId: null, discountPercent: null),
        ], '2026-12-07 12:00:00');

        self::assertSame(15, $resolver->resolveMaxDiscountPercent([1, 3, 2]));
    }

    public function testPicksMaxAcrossAncestorsInSameChain(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 20, startsAt: '2026-12-01', endsAt: '2026-12-31'),
            $this->category(id: 2, parentId: 1, discountPercent: 5, startsAt: '2026-12-01', endsAt: '2026-12-31'),
        ], '2026-12-07 12:00:00');

        self::assertSame(20, $resolver->resolveMaxDiscountPercent([2]));
    }

    public function testHiddenCategoryDiscountDoesNotApply(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, isHidden: true, discountPercent: 50, startsAt: '2026-01-01', endsAt: '2026-12-31'),
        ], '2026-12-07 12:00:00');

        self::assertSame(0, $resolver->resolveMaxDiscountPercent([1]));
    }

    public function testHiddenAncestorBlocksInheritanceButKeepsDescendantDiscount(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 30, startsAt: '2026-01-01', endsAt: '2026-12-31'),
            $this->category(id: 2, parentId: 1, isHidden: true, discountPercent: 50, startsAt: '2026-01-01', endsAt: '2026-12-31'),
            $this->category(id: 3, parentId: 2, discountPercent: 10, startsAt: '2026-01-01', endsAt: '2026-12-31'),
        ], '2026-12-07 12:00:00');

        self::assertSame(10, $resolver->resolveMaxDiscountPercent([3]));
    }

    public function testHiddenParentBlocksAncestorDiscountForVisibleChild(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 30, startsAt: '2026-01-01', endsAt: '2026-12-31'),
            $this->category(id: 2, parentId: 1, isHidden: true),
            $this->category(id: 3, parentId: 2, discountPercent: null),
        ], '2026-12-07 12:00:00');

        self::assertSame(0, $resolver->resolveMaxDiscountPercent([3]));
    }

    public function testIgnoresInvalidCategoryId(): void
    {
        $resolver = $this->makeResolver([
            $this->category(id: 1, parentId: null, discountPercent: 10, startsAt: '2026-12-01', endsAt: '2026-12-31'),
        ], '2026-12-07 12:00:00');

        self::assertSame(10, $resolver->resolveMaxDiscountPercent([999, 1]));
    }

    public function testProtectsAgainstCycles(): void
    {
        $resolver = $this->makeResolver([
            ['id' => 1, 'name' => 'A', 'parent_id' => 2, 'is_hidden' => false, 'discount_percent' => 10, 'discount_starts_at' => '2026-12-01', 'discount_ends_at' => '2026-12-31'],
            ['id' => 2, 'name' => 'B', 'parent_id' => 1, 'is_hidden' => false, 'discount_percent' => null, 'discount_starts_at' => null, 'discount_ends_at' => null],
        ], '2026-12-07 12:00:00');

        self::assertSame(10, $resolver->resolveMaxDiscountPercent([1]));
    }

    /**
     * @param array<int, array<string, mixed>> $categories
     */
    private function makeResolver(array $categories, string $now, string $clockTimezone = 'Europe/Moscow'): CategoryDiscountResolver
    {
        file_put_contents(
            $this->tempDir . '/categories.json',
            json_encode(array_values($categories), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        );

        return new CategoryDiscountResolver(
            new CategoryRepository($this->tempDir),
            FrozenClock::at($now, $clockTimezone),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function category(
        int $id,
        ?int $parentId = null,
        bool $isHidden = false,
        ?int $discountPercent = null,
        ?string $startsAt = null,
        ?string $endsAt = null,
    ): array {
        return [
            'id' => $id,
            'name' => 'Category ' . $id,
            'parent_id' => $parentId,
            'is_hidden' => $isHidden,
            'discount_percent' => $discountPercent,
            'discount_starts_at' => $startsAt,
            'discount_ends_at' => $endsAt,
        ];
    }
}
