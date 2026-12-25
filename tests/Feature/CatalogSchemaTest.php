<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CatalogSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_product_belongs_to_a_category_and_a_category_has_many_products(): void
    {
        $category = Category::factory()->create();
        $products = Product::factory()->count(2)->for($category)->create();

        $this->assertTrue($products->first()->category->is($category));
        $this->assertEqualsCanonicalizing(
            $products->pluck('id')->all(),
            $category->products()->pluck('id')->all(),
        );
    }

    public function test_the_database_refuses_to_delete_a_category_that_has_products(): void
    {
        $product = Product::factory()->create();

        try {
            $product->category->delete();
            $this->fail('Deleting a category with products should violate the foreign key.');
        } catch (QueryException) {
            $this->assertModelExists($product->category);
        }
    }

    public function test_prices_are_stored_with_two_decimals(): void
    {
        $product = Product::factory()->create(['price' => 1499.5]);

        $this->assertSame('1499.50', $product->fresh()->price);
    }

    public function test_the_seeder_creates_the_demo_user_and_catalog_and_can_run_twice(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@example.com')->sole();
        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertSame(5, Category::count());
        $this->assertSame(20, Product::count());
    }
}
