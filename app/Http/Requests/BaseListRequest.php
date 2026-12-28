<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query parameters every list endpoint accepts. A resource's list request extends this and adds its
 * own in filters(). The service must apply the shared ones too, with the BaseService helpers:
 * applySearch(), applyDateRange(), applySort() and paginateQuery().
 */
abstract class BaseListRequest extends FormRequest
{
    /**
     * Override when neither route middleware nor a policy call in the controller covers the list.
     */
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
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:50'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'per_page' => ['nullable', 'integer'],
            ...$this->filters(),
        ];
    }

    /**
     * Rules for the filters only this resource has. A key used above replaces the shared rule.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [];
    }
}
