<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Demo catalog: 5 categories with 4 products each. Safe to run more than once.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->catalog() as $categoryName => $entry) {
            $category = Category::firstOrCreate(
                ['name' => $categoryName],
                ['description' => $entry['description']],
            );

            foreach ($entry['products'] as [$name, $description, $price]) {
                Product::firstOrCreate(
                    ['name' => $name, 'category_id' => $category->id],
                    ['description' => $description, 'price' => $price],
                );
            }
        }
    }

    /**
     * @return array<string, array{description: string, products: list<array{0: string, 1: string|null, 2: string}>}>
     */
    private function catalog(): array
    {
        return [
            'Electronics' => [
                'description' => 'Computers, phones and accessories.',
                'products' => [
                    ['Laptop Pro 14', 'Business laptop with a 14-inch display and 16 GB of RAM.', '85000.00'],
                    ['Smartphone X', '6.1-inch smartphone with 128 GB of storage.', '45000.00'],
                    ['Wireless Mouse', 'Ergonomic Bluetooth mouse with a silent click.', '1500.00'],
                    ['Noise-Cancelling Headphones', 'Over-ear headphones with active noise cancelling.', '12500.00'],
                ],
            ],
            'Books' => [
                'description' => 'Printed books on software and business.',
                'products' => [
                    ['Clean Code', 'A handbook of agile software craftsmanship.', '2200.00'],
                    ['The Pragmatic Programmer', '20th anniversary edition.', '2500.00'],
                    ['Designing Data-Intensive Applications', null, '3800.00'],
                    ['Refactoring', 'Improving the design of existing code.', '2700.00'],
                ],
            ],
            'Home & Kitchen' => [
                'description' => 'Appliances and tools for the home.',
                'products' => [
                    ['Electric Kettle', '1.7-litre stainless steel kettle.', '2800.00'],
                    ['Rice Cooker', '1.8-litre rice cooker with a keep-warm mode.', '4500.00'],
                    ['Blender', '600 W blender with two jars.', '5200.00'],
                    ['Non-Stick Frying Pan', '28 cm pan with a heat-resistant handle.', '1900.00'],
                ],
            ],
            'Sports & Outdoors' => [
                'description' => 'Equipment for sports and outdoor activities.',
                'products' => [
                    ['Cricket Bat', 'English willow bat, full size.', '9500.00'],
                    ['Football', 'Size 5 match ball.', '1800.00'],
                    ['Yoga Mat', '6 mm non-slip mat.', '1200.00'],
                    ['Camping Tent', 'Two-person waterproof tent.', '7800.00'],
                ],
            ],
            'Clothing' => [
                'description' => 'Everyday clothing and footwear.',
                'products' => [
                    ['Cotton T-Shirt', 'Crew-neck t-shirt in 100% cotton.', '650.00'],
                    ['Denim Jeans', 'Slim-fit jeans.', '2400.00'],
                    ['Running Shoes', 'Lightweight shoes with cushioned soles.', '5600.00'],
                    ['Winter Jacket', null, '6900.00'],
                ],
            ],
        ];
    }
}
