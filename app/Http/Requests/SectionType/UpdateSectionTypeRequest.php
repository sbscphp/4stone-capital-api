<?php

namespace App\Http\Requests\SectionType;

use Illuminate\Contracts\Validation\ValidationRule;

class UpdateSectionTypeRequest extends CreateSectionTypeRequest
{
    /**
     * The create rules, applied only to what is sent. Content and the frontend know a type by its
     * key, so the key may be sent back but not changed.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = $this->detailRules();

        foreach (['name', 'description', 'is_active', 'fields'] as $field) {
            array_unshift($rules[$field], 'sometimes');
        }

        return ['key' => ['sometimes', "in:{$this->route('sectionType')->key}"], ...$rules];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'key.in' => 'The key of a section type cannot be changed.'];
    }
}
