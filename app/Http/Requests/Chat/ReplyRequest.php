<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class ReplyRequest extends FormRequest
{
    public function authorize(): bool { return auth()->check(); }

    public function rules(): array
    {
        return [
            'chat_id'       => ['required', 'string'],
            'message'       => ['required', 'string', 'max:4096'],
            'from_template' => ['nullable', 'boolean'],
        ];
    }
}
