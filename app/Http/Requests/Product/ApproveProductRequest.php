<?php

namespace App\Http\Requests\Product;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Records that the SEC approved a product.
 */
class ApproveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sec_approval_reference' => ['required', 'string', 'max:255'],
            'sec_approved_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
