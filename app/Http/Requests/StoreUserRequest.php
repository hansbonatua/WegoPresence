<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', 'exists:roles,id', Rule::in($this->assignableRoleIds())],
            'office_id' => ['required', 'integer', 'exists:offices,id'],
            'supervisor_id' => ['nullable', 'integer', 'exists:users,id'],
            'nip' => ['required', 'string', 'max:20', 'unique:users,nip'],
            'name' => ['required', 'string', 'max:100'],
            'position' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'join_date' => ['required', 'date'],
            'city' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(['pending', 'active', 'rejected'])],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'carry_over_days' => ['nullable', 'integer', 'min:0'],
            'annual_quota_days' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * The role ids the authenticated user is allowed to assign. Super
     * admins can assign every role; HRD users can assign every role except
     * super admin; other users cannot assign any role.
     *
     * @return array<int, int>
     */
    private function assignableRoleIds(): array
    {
        $user = $this->user();

        if ($user?->isSuperAdmin()) {
            return array_values(Role::pluck('id')->all());
        }

        if ($user?->isAdmin()) {
            // `admin` is a legacy role: it stays assignable so existing
            // accounts with that role can still be created.
            return array_values(Role::whereIn('name', ['user', 'manager', 'hrd', 'director', 'admin'])->pluck('id')->all());
        }

        return array_values(array_filter([Role::where('name', 'user')->value('id')]));
    }
}
