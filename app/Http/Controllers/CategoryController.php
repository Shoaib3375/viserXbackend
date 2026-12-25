<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexCategoryRequest;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CategoryController extends Controller
{
    public function index(IndexCategoryRequest $request): AnonymousResourceCollection
    {
        $categories = Category::query()
            ->withCount('products')
            ->orderBy('name')
            ->orderBy('id');

        if ($request->wantsAll()) {
            return CategoryResource::collection($categories->get());
        }

        return CategoryResource::collection(
            $categories->paginate($request->perPage())->withQueryString()
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());

        return (new CategoryResource($category->loadCount('products')))
            ->additional(['message' => 'Category created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category->loadCount('products'));
    }

    public function update(UpdateCategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());

        return (new CategoryResource($category->loadCount('products')))
            ->additional(['message' => 'Category updated successfully.']);
    }

    public function destroy(Category $category): JsonResponse|Response
    {
        $productsCount = $category->products()->count();

        if ($productsCount > 0) {
            return $this->categoryInUse($productsCount);
        }

        try {
            $category->delete();
        } catch (QueryException $exception) {
            // A product was added after the check above, so the foreign key
            // (ON DELETE RESTRICT) blocked the delete. SQLSTATE class 23 = integrity constraint.
            if (! str_starts_with((string) $exception->getCode(), '23')) {
                throw $exception;
            }

            return $this->categoryInUse($category->products()->count());
        }

        return response()->noContent();
    }

    private function categoryInUse(int $productsCount): JsonResponse
    {
        return response()->json([
            'message' => 'Category cannot be deleted while it has products.',
            'products_count' => $productsCount,
        ], 409);
    }
}
