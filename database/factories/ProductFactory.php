<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => Str::title(fake()->words(3, true)),
            'description' => fake()->optional()->sentence(12),
            'price' => number_format(fake()->randomFloat(2, 1, 100000), 2, '.', ''),
            'category_id' => Category::factory(),
        ];
    }
}
