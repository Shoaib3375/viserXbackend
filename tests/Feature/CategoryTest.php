<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private const CATEGORY_STRUCTURE = ['id', 'name', 'description', 'products_count', 'created_at', 'updated_at'];

    public function test_category_endpoints_require_authentication(): void
    {
        $category = Category::factory()->create();

        $this->getJson('/api/categories')->assertUnauthorized();
        $this->postJson('/api/categories', ['name' => 'Books'])->assertUnauthorized();
        $this->getJson("/api/categories/{$category->id}")->assertUnauthorized();
        $this->putJson("/api/categories/{$category->id}", ['name' => 'Books'])->assertUnauthorized();
        $this->patchJson("/api/categories/{$category->id}", ['name' => 'Books'])->assertUnauthorized();
        $this->deleteJson("/api/categories/{$category->id}")->assertUnauthorized();

        $this->assertDatabaseMissing('categories', ['name' => 'Books']);
        $this->assertModelExists($category);
    }

    public function test_categories_are_listed_by_name_with_product_counts_and_pagination(): void
    {
        $books = Category::factory()->create(['name' => 'Books']);
        Category::factory()->create(['name' => 'Appliances']);
        Product::factory()->count(3)->for($books)->create();

        $this->getJson('/api/categories', $this->authHeaders())
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => self::CATEGORY_STRUCTURE],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
            ])
            ->assertJsonPath('data.0.name', 'Appliances')
            ->assertJsonPath('data.0.products_count', 0)
            ->assertJsonPath('data.1.name', 'Books')
            ->assertJsonPath('data.1.products_count', 3)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 10);
    }

    public function test_the_category_list_honours_page_and_per_page(): void
    {
        foreach (['A', 'B', 'C', 'D', 'E'] as $letter) {
            Category::factory()->create(['name' => "Category {$letter}"]);
        }

        $this->getJson('/api/categories?per_page=2&page=3', $this->authHeaders())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Category E')
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 5);
    }

    public function test_an_invalid_per_page_value_is_rejected(): void
    {
        $headers = $this->authHeaders();

        foreach (['0', '101', 'abc'] as $perPage) {
            $this->getJson("/api/categories?per_page={$perPage}", $headers)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('per_page');
        }
    }

    public function test_all_categories_can_be_listed_without_pagination(): void
    {
        Category::factory()->count(15)->create();

        $this->getJson('/api/categories?all=1', $this->authHeaders())
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonMissingPath('meta');
    }

    public function test_a_category_can_be_created(): void
    {
        $this->postJson('/api/categories', [
            'name' => 'Electronics',
            'description' => 'Devices and gadgets',
        ], $this->authHeaders())
            ->assertCreated()
            ->assertJsonStructure(['message', 'data' => self::CATEGORY_STRUCTURE])
            ->assertJsonPath('message', 'Category created successfully.')
            ->assertJsonPath('data.name', 'Electronics')
            ->assertJsonPath('data.description', 'Devices and gadgets')
            ->assertJsonPath('data.products_count', 0);

        $this->assertDatabaseHas('categories', ['name' => 'Electronics', 'description' => 'Devices and gadgets']);
    }

    public function test_the_description_is_optional(): void
    {
        $this->postJson('/api/categories', ['name' => 'Toys'], $this->authHeaders())
            ->assertCreated()
            ->assertJsonPath('data.description', null);
    }

    public function test_creating_a_category_validates_the_input(): void
    {
        Category::factory()->create(['name' => 'Books']);
        $headers = $this->authHeaders();

        $this->postJson('/api/categories', [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'required']);

        $this->postJson('/api/categories', ['name' => 'Books'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'already been taken']);

        $this->postJson('/api/categories', [
            'name' => Str::repeat('a', 256),
            'description' => Str::repeat('b', 1001),
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'description']);

        $this->assertDatabaseCount('categories', 1);
    }

    public function test_a_category_can_be_shown(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(2)->for($category)->create();

        $this->getJson("/api/categories/{$category->id}", $this->authHeaders())
            ->assertOk()
            ->assertJsonStructure(['data' => self::CATEGORY_STRUCTURE])
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.name', $category->name)
            ->assertJsonPath('data.products_count', 2);
    }

    public function test_a_missing_category_returns_404(): void
    {
        $headers = $this->authHeaders();

        $this->getJson('/api/categories/999', $headers)
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
        $this->putJson('/api/categories/999', ['name' => 'Books'], $headers)->assertNotFound();
        $this->patchJson('/api/categories/999', ['name' => 'Books'], $headers)->assertNotFound();
        $this->deleteJson('/api/categories/999', [], $headers)->assertNotFound();
    }

    public function test_a_category_can_be_replaced_with_put(): void
    {
        $category = Category::factory()->create(['name' => 'Old name', 'description' => 'Old description']);

        $this->putJson("/api/categories/{$category->id}", [
            'name' => 'New name',
            'description' => 'New description',
        ], $this->authHeaders())
            ->assertOk()
            ->assertJsonPath('message', 'Category updated successfully.')
            ->assertJsonPath('data.name', 'New name')
            ->assertJsonPath('data.description', 'New description');

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'New name']);
    }

    public function test_put_requires_the_name_but_may_keep_the_current_one(): void
    {
        $category = Category::factory()->create(['name' => 'Books']);
        $headers = $this->authHeaders();

        $this->putJson("/api/categories/{$category->id}", ['description' => 'Only a description'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        // Re-saving its own name does not trip the unique rule.
        $this->putJson("/api/categories/{$category->id}", ['name' => 'Books', 'description' => 'Updated'], $headers)
            ->assertOk()
            ->assertJsonPath('data.description', 'Updated');
    }

    public function test_patch_updates_only_the_fields_sent(): void
    {
        $category = Category::factory()->create(['name' => 'Books', 'description' => 'Original']);

        $this->patchJson("/api/categories/{$category->id}", ['description' => 'Changed'], $this->authHeaders())
            ->assertOk()
            ->assertJsonPath('data.name', 'Books')
            ->assertJsonPath('data.description', 'Changed');
    }

    public function test_updating_to_another_categorys_name_is_rejected(): void
    {
        Category::factory()->create(['name' => 'Books']);
        $category = Category::factory()->create(['name' => 'Music']);

        $this->patchJson("/api/categories/{$category->id}", ['name' => 'Books'], $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Music']);
    }

    public function test_an_empty_category_can_be_deleted(): void
    {
        $category = Category::factory()->create();

        $this->deleteJson("/api/categories/{$category->id}", [], $this->authHeaders())
            ->assertNoContent();

        $this->assertModelMissing($category);
    }

    public function test_a_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(2)->for($category)->create();

        $this->deleteJson("/api/categories/{$category->id}", [], $this->authHeaders())
            ->assertConflict()
            ->assertExactJson([
                'message' => 'Category cannot be deleted while it has products.',
                'products_count' => 2,
            ]);

        $this->assertModelExists($category);
        $this->assertDatabaseCount('products', 2);
    }

    public function test_a_product_added_while_deleting_is_still_protected_by_the_foreign_key(): void
    {
        $category = Category::factory()->create();

        // Simulate a concurrent request adding a product after the "has products?" check.
        Category::deleting(function (Category $deleting) {
            Product::factory()->for($deleting)->create();
        });

        $this->deleteJson("/api/categories/{$category->id}", [], $this->authHeaders())
            ->assertConflict()
            ->assertJsonPath('products_count', 1);

        $this->assertModelExists($category);
    }
}
