<?php

namespace App\Data;

use App\Models\Product;

/**
 * The product details at the moment a change happened.
 *
 * A queued job that stores only the model's id would reload the product when the
 * worker runs, so a "created" email processed after a later update would show the
 * updated values. Copying the values at dispatch time keeps each email accurate.
 */
final readonly class ProductSnapshot
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public string $price,
        public ?string $categoryName,
    ) {}

    public static function fromProduct(Product $product): self
    {
        $product->loadMissing('category:id,name');

        return new self(
            id: $product->id,
            name: $product->name,
            description: $product->description,
            price: (string) $product->price,
            categoryName: $product->category?->name,
        );
    }
}
