<?php

namespace App\Http\Requests;

/**
 * PUT replaces the product, so name, price and category_id are required.
 * PATCH may send only the fields that change; any field it does send must still be valid.
 */
class UpdateProductRequest extends StoreProductRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->productRules($this->isMethod('PATCH') ? 'sometimes' : 'required');
    }
}
