<?php

namespace App\Http\Requests;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;

class HandOverMeterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('meter'))
            && $this->user()->can('create', Account::class);
    }

    public function rules(): array
    {
        return [
            'handover_date' => ['required', 'date', 'before_or_equal:today'],
            'reading_value' => ['required', 'numeric', 'min:0', 'max:999999'],
            'to_account_id' => ['nullable', 'integer', 'exists:accounts,id,deleted_at,NULL'],
            'name' => ['required_without:to_account_id', 'nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'transfer_debt' => ['boolean'],
            'notes' => ['required_if_accepted:transfer_debt', 'nullable', 'string', 'max:1000'],
            'confirm' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required_without' => "Enter the new holder's name, or choose an existing account.",
            'notes.required_if_accepted' => 'Note who agreed to take over the debt, and when.',
        ];
    }
}
