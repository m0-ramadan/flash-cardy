<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    private const BLOCKED_DOMAINS = [
        'mailinator.com',
        'example.com',
        'example.org',
        'example.net',
        'example.invalid',
        'mailto.plus',
        'test.com',
        'yopmail.com',
        'guerrillamail.com',
        '10minutemail.com',
        'tempmail.com',
        'temp-mail.org',
        'trashmail.com',
        'sharklasers.com',
        'dispostable.com',
        'maildrop.cc',
        'fakeinbox.com',
        'getnada.com',
        'b.c',
    ];

    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'unique:users,email',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $domain = mb_strtolower((string) substr(strrchr((string) $value, '@') ?: '', 1));
                    if ($domain === '' || !str_contains($domain, '.') || in_array($domain, self::BLOCKED_DOMAINS, true)) {
                        $fail('يرجى استخدام بريد إلكتروني حقيقي وصالح للتسجيل.');
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'min:8', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if ($this->has('email')) {
            $merge['email'] = mb_strtolower(trim((string) $this->email));
        }
        if ($this->has('name')) {
            $merge['name'] = trim((string) $this->name);
        }
        if ($this->has('phone') && $this->phone !== null) {
            $merge['phone'] = trim((string) $this->phone);
        }
        if (!empty($merge)) {
            $this->merge($merge);
        }
    }
}
