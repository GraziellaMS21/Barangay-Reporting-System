<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartnerAgencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $agency = $this->route('agency');
        $agencyId = is_object($agency) ? $agency->id : $agency;

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('partner_agencies', 'name')->ignore($agencyId)],
            'code' => ['nullable', 'string', 'max:60', Rule::unique('partner_agencies', 'code')->ignore($agencyId)],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => [
                'nullable',
                'string',
                'max:50',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    $normalized = strtolower(trim((string) $value));
                    if ($normalized === '') {
                        return;
                    }
                    if (in_array($normalized, ['n/a', 'na', 'none', 'tbd', '062-991-000x'], true) || preg_match('/000x$/i', $normalized)) {
                        $fail('Please enter a real phone number or leave this field blank.');
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
