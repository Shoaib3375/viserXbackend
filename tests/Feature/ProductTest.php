<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT_STRUCTURE = [
        'id', 'name', 'description', 'price', 'category_id',
        'category' => ['id', 'name'],
        'created_at', 'updated_at',
    ];

    public function test_product_endpoints_require_authentication(): void
    {
        $product = Product::factory()->create();
        $payload = ['name' => 'Laptop', 'price' => 10, 'category_id' => $product->category_id];

        $this->getJson('/api/products')->assertUnauthorized();
        $this->postJson('/api/products', $payload)->assertUnauthorized();
        $this->getJson("/api/products/{$product->id}")->assertUnauthorized();
        $this->putJson("/api/products/{$product->id}", $payload)->assertUnauthorized();
        $this->patchJson("/api/products/{$product->id}", $payload)->assertUnauthorized();
        $this->deleteJson("/api/products/{$product->id}")->assertUnauthorized();

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseMissing('products', ['name' => 'Laptop']);
    }

    public function test_products_are_listed_newest_first_with_their_category_name(): void
    {
        $electronics = Category::factory()->create(['name' => 'Electronics']);
        $books = Category::factory()->create(['name' => 'Books']);
        Product::factory()->for($books)->create(['name' => 'Clean Code', 'price' => '2200.00']);
        Product::factory()->for($electronics)->create(['name' => 'Laptop', 'price' => '85000.00']);

        $this->getJson('/api/products', $this->authHeaders())
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => self::PRODUCT_STRUCTURE],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
            ])
            ->assertJsonPath('data.0.name', 'Laptop')
            ->assertJsonPath('data.0.price', '85000.00')
            ->assertJsonPath('data.0.category', ['id' => $electronics->id, 'name' => 'Electronics'])
            ->assertJsonPath('data.1.name', 'Clean Code')
            ->assertJsonPath('data.1.category.name', 'Books')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_product_list_is_paginated(): void
    {
        Product::factory()->count(12)->create();
        $headers = $this->authHeaders();

        $this->getJson('/api/products', $headers)
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 12);

        $this->getJson('/api/products?page=2', $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2);

        $this->getJson('/api/products?per_page=5', $headers)
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/products?per_page=500', $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_listing_products_does_not_run_a_query_per_product(): void
    {
        $headers = $this->authHeaders();

        Product::factory()->count(2)->create();
        $fewProductsQueries = $this->countQueries(fn () => $this->getJson('/api/products', $headers)->assertOk());

        Product::factory()->count(8)->create();
        $manyProductsQueries = $this->countQueries(fn () => $this->getJson('/api/products', $headers)->assertOk());

        $this->assertSame($fewProductsQueries, $manyProductsQueries);
    }

    public function test_a_product_can_be_shown_with_its_category(): void
    {
        $category = Category::factory()->create(['name' => 'Electronics']);
        $product = Product::factory()->for($category)->create([
            'name' => 'Laptop',
            'description' => 'Business laptop',
            'price' => '85000.00',
        ]);

        $this->getJson("/api/products/{$product->id}", $this->authHeaders())
            ->assertOk()
            ->assertJsonStructure(['data' => self::PRODUCT_STRUCTURE])
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', 'Laptop')
            ->assertJsonPath('data.description', 'Business laptop')
            ->assertJsonPath('data.price', '85000.00')
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonPath('data.category.name', 'Electronics');
    }

    public function test_a_missing_product_returns_404(): void
    {
        $headers = $this->authHeaders();
        $payload = ['name' => 'Laptop', 'price' => 10, 'category_id' => Category::factory()->create()->id];

        $this->getJson('/api/products/999', $headers)
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
        $this->putJson('/api/products/999', $payload, $headers)->assertNotFound();
        $this->patchJson('/api/products/999', $payload, $headers)->assertNotFound();
        $this->deleteJson('/api/products/999', [], $headers)->assertNotFound();
    }

    public function test_a_product_can_be_created(): void
    {
        $category = Category::factory()->create(['name' => 'Electronics']);

        $this->postJson('/api/products', [
            'name' => 'Laptop',
            'description' => 'Business laptop',
            'price' => 85000,
            'category_id' => $category->id,
        ], $this->authHeaders())
            ->assertCreated()
            ->assertJsonStructure(['message', 'data' => self::PRODUCT_STRUCTURE])
            ->assertJsonPath('message', 'Product created successfully.')
            ->assertJsonPath('data.name', 'Laptop')
            ->assertJsonPath('data.price', '85000.00')
            ->assertJsonPath('data.category', ['id' => $category->id, 'name' => 'Electronics']);

        $this->assertDatabaseHas('products', [
            'name' => 'Laptop',
            'description' => 'Business laptop',
            'price' => '85000.00',
            'category_id' => $category->id,
        ]);
    }

    public function test_the_description_is_optional_and_numeric_strings_are_accepted_as_prices(): void
    {
        $category = Category::factory()->create();

        $this->postJson('/api/products', [
            'name' => 'Cable',
            'price' => '1499.5',
            'category_id' => $category->id,
        ], $this->authHeaders())
            ->assertCreated()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.price', '1499.50');
    }

    public function test_creating_a_product_requires_the_mandatory_fields(): void
    {
        $this->postJson('/api/products', [], $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'price', 'category_id'])
            ->assertJsonMissingValidationErrors('description');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_creating_a_product_validates_each_field(): void
    {
        $category = Category::factory()->create();
        $headers = $this->authHeaders();
        $valid = ['name' => 'Laptop', 'price' => 100, 'category_id' => $category->id];

        $invalidCases = [
            'negative price' => [['price' => -1], 'price'],
            'three decimals' => [['price' => '10.999'], 'price'],
            'non-numeric price' => [['price' => 'ten'], 'price'],
            'price above DECIMAL(12,2)' => [['price' => '10000000000.00'], 'price'],
            'unknown category' => [['category_id' => 999], 'category_id'],
            'non-integer category' => [['category_id' => 'abc'], 'category_id'],
            'name too long' => [['name' => Str::repeat('a', 256)], 'name'],
            'description too long' => [['description' => Str::repeat('a', 2001)], 'description'],
        ];

        foreach ($invalidCases as $case => [$override, $field]) {
            $this->postJson('/api/products', array_merge($valid, $override), $headers)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field, 'errors', "Case '{$case}' should fail on {$field}.");
        }

        $this->assertDatabaseCount('products', 0);
    }

    public function test_an_unknown_category_gets_a_readable_message(): void
    {
        $this->postJson('/api/products', ['name' => 'Laptop', 'price' => 1, 'category_id' => 999], $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('errors.category_id.0', 'The selected category does not exist.');
    }

    public function test_a_product_can_be_replaced_with_put(): void
    {
        $books = Category::factory()->create(['name' => 'Books']);
        $electronics = Category::factory()->create(['name' => 'Electronics']);
        $product = Product::factory()->for($books)->create();

        $this->putJson("/api/products/{$product->id}", [
            'name' => 'E-reader',
            'description' => 'Six-inch screen',
            'price' => '12999.99',
            'category_id' => $electronics->id,
        ], $this->authHeaders())
            ->assertOk()
            ->assertJsonPath('message', 'Product updated successfully.')
            ->assertJsonPath('data.name', 'E-reader')
            ->assertJsonPath('data.price', '12999.99')
            ->assertJsonPath('data.category', ['id' => $electronics->id, 'name' => 'Electronics']);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'E-reader',
            'category_id' => $electronics->id,
        ]);
    }

    public function test_put_requires_all_mandatory_fields(): void
    {
        $product = Product::factory()->create();

        $this->putJson("/api/products/{$product->id}", ['name' => 'Only a name'], $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price', 'category_id']);

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => $product->name]);
    }

    public function test_patch_updates_only_the_fields_sent(): void
    {
        $product = Product::factory()->create(['name' => 'Laptop', 'price' => '100.00']);

        $this->patchJson("/api/products/{$product->id}", ['price' => '120.50'], $this->authHeaders())
            ->assertOk()
            ->assertJsonPath('data.name', 'Laptop')
            ->assertJsonPath('data.price', '120.50')
            ->assertJsonPath('data.category_id', $product->category_id);
    }

    public function test_patch_still_validates_the_fields_it_sends(): void
    {
        $product = Product::factory()->create(['price' => '100.00']);

        $this->patchJson("/api/products/{$product->id}", ['price' => -5, 'category_id' => 999], $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price', 'category_id']);

        $this->assertSame('100.00', $product->fresh()->price);
    }

    public function test_a_product_can_be_deleted(): void
    {
        $product = Product::factory()->create();
        $headers = $this->authHeaders();

        $this->deleteJson("/api/products/{$product->id}", [], $headers)->assertNoContent();

        $this->assertModelMissing($product);
        $this->deleteJson("/api/products/{$product->id}", [], $headers)->assertNotFound();
    }

    private function countQueries(callable $callback): int
    {
        // Start each measured request with a cold guard, so both include the user lookup.
        $this->app['auth']->forgetGuards();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
