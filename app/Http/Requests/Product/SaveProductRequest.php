<?php

namespace App\Http\Requests\Product;

use App\Enums\ProductTypeEnum;
use App\Enums\RiskLevelEnum;
use App\Http\Requests\Concerns\ValidatesContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates and updates a product. Its status is not here: that has its own endpoints.
 */
class SaveProductRequest extends FormRequest
{
    use ValidatesContent;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];

        return [
            'slug' => [...$presence, ...$this->slugRules('products', $this->route('product'))],
            'name' => [...$presence, 'string', 'max:255'],
            'erp_code' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('products', 'erp_code')->ignore($this->route('product'))],
            'type' => [...$presence, 'string', Rule::enum(ProductTypeEnum::class)],
            'risk_level' => ['sometimes', 'nullable', 'string', Rule::enum(RiskLevelEnum::class)],
            'min_investment' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'currency' => ['sometimes', 'required', 'string', 'regex:/^[A-Z]{3}$/'],
            'position' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            ...$this->contentRules(),
        ];
    }
}
