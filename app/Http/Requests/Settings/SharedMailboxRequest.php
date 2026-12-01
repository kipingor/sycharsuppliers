<?php

namespace App\Http\Requests\Settings;

use App\Models\SystemSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SharedMailboxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', SystemSetting::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => strtolower(trim($email))]);
        }
    }

    public function rules(): array
    {
        $mailbox = $this->route('sharedMailbox');

        return [
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('shared_mailboxes', 'email')->ignore($mailbox?->id),
            ],
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where('guard_name', 'web'),
            ],
        ];
    }
}
