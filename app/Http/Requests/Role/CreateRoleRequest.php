<?php

namespace App\Http\Requests\Role;

use App\Enums\PermissionEnum;
use App\Models\Role;
use App\Services\Role\RoleService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateRoleRequest extends FormRequest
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
            'label' => ['required', 'string', 'max:100', Rule::unique('roles', 'label')->ignore($this->route('role')), $this->hasFreeName(...)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', 'distinct', Rule::enum(PermissionEnum::class)],
        ];
    }

    /**
     * Different labels can give the same name ("Fund-manager", "Fund manager").
     */
    private function hasFreeName(string $attribute, mixed $value, Closure $fail): void
    {
        $name = is_string($value) ? RoleService::nameFor($value) : '';

        $isTaken = Role::query()
            ->where('name', $name)
            ->where('guard_name', Role::GUARD)
            ->whereKeyNot($this->route('role')?->getKey())
            ->exists();

        if ($name === '' || $isTaken) {
            $fail('Choose a different role name.');
        }
    }
}
