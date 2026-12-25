<?php

namespace App\Http\Requests;

/**
 * GET /api/categories accepts ?all=1 to return every category without pagination
 * (used to fill the category dropdown of the product form).
 */
class IndexCategoryRequest extends PaginatedIndexRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'all' => ['sometimes', 'boolean'],
        ];
    }

    public function wantsAll(): bool
    {
        return $this->boolean('all');
    }
}
