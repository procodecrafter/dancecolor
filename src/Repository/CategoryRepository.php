<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Category;

final class CategoryRepository extends JsonRepository
{
    /** @var array<int, Category>|null */
    private ?array $categoriesById = null;

    public function findById(int $id): ?Category
    {
        $categories = $this->allIndexedById();

        return $categories[$id] ?? null;
    }

    /**
     * @return array<int, Category>
     */
    public function allIndexedById(): array
    {
        if ($this->categoriesById !== null) {
            return $this->categoriesById;
        }

        $this->categoriesById = [];
        foreach ($this->readJsonFile('categories.json') as $row) {
            if (!is_array($row)) {
                continue;
            }

            $category = Category::fromArray($row);
            $this->categoriesById[$category->id] = $category;
        }

        return $this->categoriesById;
    }
}
