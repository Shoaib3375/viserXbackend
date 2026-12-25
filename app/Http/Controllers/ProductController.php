<?php

namespace App\Http\Controllers;

use App\Enums\ProductOperation;
use App\Http\Requests\PaginatedIndexRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Jobs\SendProductNotification;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(PaginatedIndexRequest $request): AnonymousResourceCollection
    {
        // Eager-load only the category columns the response needs (no N+1 queries).
        $products = Product::query()
            ->with('category:id,name')
            ->latest('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = DB::transaction(function () use ($request) {
            $product = Product::create($request->validated());

            // Queued, not sent here. The job is pushed once the transaction commits.
            SendProductNotification::dispatch($product, ProductOperation::Created, now());

            return $product;
        });

        return (new ProductResource($product->load('category:id,name')))
            ->additional(['message' => 'Product created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load('category:id,name'));
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        DB::transaction(function () use ($request, $product) {
            $product->update($request->validated());

            SendProductNotification::dispatch($product, ProductOperation::Updated, now());
        });

        return (new ProductResource($product->load('category:id,name')))
            ->additional(['message' => 'Product updated successfully.']);
    }

    public function destroy(Product $product): Response
    {
        $product->delete();

        return response()->noContent();
    }
}
