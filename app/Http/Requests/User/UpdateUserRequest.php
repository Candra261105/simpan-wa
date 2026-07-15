<?php

namespace App\Http\Requests\User;

use App\Support\UserHierarchy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $userId     = $this->route('id');
        $assignable = UserHierarchy::assignableRoles($this->user());

        return [
            'nama'     => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', "unique:users,username,{$userId}"],
            'password' => ['nullable', 'string', Password::min(6)],
            'role'     => ['required', Rule::in($assignable)],
            'wilayah'  => ['required', 'string', 'max:150', Rule::in(UserHierarchy::wilayahForRole($this->user(), $this->input('role', '')))],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $role    = $this->input('role');
            $wilayah = $this->input('wilayah');
            if ($role && $wilayah && ! UserHierarchy::wilayahMatchesRole($role, $wilayah)) {
                $v->errors()->add('wilayah', 'Wilayah tidak sesuai dengan role yang dipilih.');
            }
        });
    }
}
