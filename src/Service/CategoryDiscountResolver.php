<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Category;
use App\Repository\CategoryRepository;
use App\Service\Clock\ClockInterface;
use DateTimeImmutable;
use DateTimeZone;

final readonly class CategoryDiscountResolver
{
    public function __construct(
        private CategoryRepository $categoryRepository,
        private ClockInterface $clock,
        private string $timezone = 'Europe/Moscow',
    ) {
    }

    /**
     * @param int[] $categoryIds
     */
    public function resolveMaxDiscountPercent(array $categoryIds): int
    {
        $today = $this->today();
        $maxDiscount = 0;

        foreach ($categoryIds as $categoryId) {
            $maxDiscount = max($maxDiscount, $this->resolveForCategoryChain((int) $categoryId, $today));
        }

        return $maxDiscount;
    }

    private function today(): string
    {
        return $this->clock->now()
            ->setTimezone(new DateTimeZone($this->timezone))
            ->format('Y-m-d');
    }

    private function resolveForCategoryChain(int $categoryId, string $today): int
    {
        $maxDiscount = 0;
        $currentId = $categoryId;
        $visitedIds = [];

        while ($currentId !== null) {
            if (isset($visitedIds[$currentId])) {
                // Cyclic category graph in data: fail safe by ignoring this chain tail.
                break;
            }
            $visitedIds[$currentId] = true;

            $category = $this->categoryRepository->findById($currentId);
            if ($category === null) {
                break;
            }

            if ($category->isHidden) {
                // Hidden category blocks its own promo and promos of ancestors in this chain.
                // Discounts already found in non-hidden descendants remain valid.
                break;
            }

            $discount = $this->getActiveDiscountPercent($category, $today);
            if ($discount > $maxDiscount) {
                $maxDiscount = $discount;
            }

            $currentId = $category->parentId;
        }

        return $maxDiscount;
    }

    private function getActiveDiscountPercent(Category $category, string $today): int
    {
        $percent = $category->discountPercent;
        if ($percent === null || $percent <= 0) {
            return 0;
        }

        if ($percent > 100) {
            return 0;
        }

        $startsAt = $category->discountStartsAt;
        $endsAt = $category->discountEndsAt;

        // No dates means the discount is treated as always active.
        if ($startsAt === null && $endsAt === null) {
            return $percent;
        }

        // Partially configured dates are invalid.
        if ($startsAt === null || $endsAt === null) {
            return 0;
        }

        if (!$this->isValidDate($startsAt) || !$this->isValidDate($endsAt)) {
            return 0;
        }

        if ($startsAt > $endsAt) {
            return 0;
        }

        if ($today < $startsAt || $today > $endsAt) {
            return 0;
        }

        return $percent;
    }

    private function isValidDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
