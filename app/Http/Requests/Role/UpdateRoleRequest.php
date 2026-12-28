<?php

namespace App\Http\Requests\Role;

use Illuminate\Contracts\Validation\ValidationRule;

class UpdateRoleRequest extends CreateRoleRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('role'));
    }

    /**
     * The create rules, applied only to the fields that are sent.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        foreach (['label', 'description', 'permissions'] as $field) {
            array_unshift($rules[$field], 'sometimes');
        }

        return $rules;
    }
}
