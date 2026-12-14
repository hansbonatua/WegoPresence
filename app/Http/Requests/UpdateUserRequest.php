<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
        $userId = $this->route('user')->id;

        return [
            'role_id' => ['required', 'integer', 'exists:roles,id', Rule::in($this->assignableRoleIds())],
            'office_id' => ['required', 'integer', 'exists:offices,id'],
            'supervisor_id' => ['nullable', 'integer', 'exists:users,id'],
            'nip' => ['required', 'string', 'max:20', Rule::unique('users', 'nip')->ignore($userId)],
            'name' => ['required', 'string', 'max:100'],
            'position' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['required', 'string', 'max:20'],
            'join_date' => ['required', 'date'],
            'city' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(['pending', 'active', 'rejected'])],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'carry_over_days' => ['nullable', 'integer', 'min:0'],
            'annual_quota_days' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * The role ids the authenticated user is allowed to assign. Super
     * admins can assign every role; HRD users can assign every role except
     * super admin; other users cannot assign any role. The current role of
     * the edited user is always allowed, so saving a profile never fails
     * just because the role was left unchanged.
     *
     * @return array<int, int>
     */
    private function assignableRoleIds(): array
    {
        $user = $this->user();

        if ($user?->isSuperAdmin()) {
            $ids = array_values(Role::pluck('id')->all());
        } elseif ($user?->isAdmin()) {
            // `admin` is a legacy role: it stays assignable so existing
            // accounts with that role can still be created or edited.
            $ids = array_values(Role::whereIn('name', ['user', 'manager', 'hrd', 'director', 'admin'])->pluck('id')->all());
        } else {
            $ids = array_values(array_filter([Role::where('name', 'user')->value('id')]));
        }

        $target = $this->route('user');
        $currentRoleId = $target instanceof User ? $target->role_id : null;

        if ($currentRoleId !== null) {
            $ids[] = $currentRoleId;
        }

        return array_values(array_unique($ids));
    }
}
