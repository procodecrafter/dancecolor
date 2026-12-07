<?php

declare(strict_types=1);

namespace App\Repository;

use App\Model\Product;

final class ProductRepository extends JsonRepository
{
    /** @var array<int, Product>|null */
    private ?array $productsById = null;

    public function findById(int $id): ?Product
    {
        $products = $this->allIndexedById();

        return $products[$id] ?? null;
    }

    /**
     * @return array<int, Product>
     */
    public function allIndexedById(): array
    {
        if ($this->productsById !== null) {
            return $this->productsById;
        }

        $this->productsById = [];
        foreach ($this->readJsonFile('products.json') as $row) {
            if (!is_array($row)) {
                continue;
            }

            $product = Product::fromArray($row);
            $this->productsById[$product->id] = $product;
        }

        return $this->productsById;
    }
}
