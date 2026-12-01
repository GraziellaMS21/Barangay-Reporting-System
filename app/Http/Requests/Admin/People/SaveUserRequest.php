<?php

namespace App\Http\Requests\Admin\People;

use App\Models\User;
use App\Support\BarangayPosition;
use App\Support\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('users.manage');
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('partner_agency_id') && $this->has('office_id')) {
            $this->merge(['partner_agency_id' => $this->input('office_id')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User|null $managedUser */
        $managedUser = $this->route('user');
        $isUpdate = $managedUser instanceof User;

        $emailRule = Rule::unique('users', 'email');
        if ($isUpdate) {
            $emailRule->ignore($managedUser->id);
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', $emailRule],
            'role' => ['required', Rule::in(UserRole::all())],
            'position' => [
                Rule::prohibitedIf(fn () => $this->input('role') === UserRole::AGENCY),
                'nullable',
                'string',
                Rule::in(BarangayPosition::values()),
            ],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'term_start' => ['nullable', 'date'],
            'term_end' => ['nullable', 'date', 'after_or_equal:term_start'],
            'is_signatory' => ['sometimes', 'boolean'],
            'signature' => ['nullable', 'image', 'mimes:png', 'max:1024'],
            'remove_signature' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'partner_agency_id' => [
                Rule::requiredIf(fn () => $this->input('role') === UserRole::AGENCY),
                Rule::prohibitedIf(fn () => in_array($this->input('role'), [UserRole::ADMIN, UserRole::STAFF], true)),
                'nullable',
                Rule::exists('partner_agencies', 'id'),
            ],
            'password' => [
                'nullable',
                'string',
                'min:10',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $email = (string) $this->input('email', '');
                    if ($value && $email !== '' && strcasecmp((string) $value, $email) === 0) {
                        $fail('The password must be different from the email address.');
                    }
                },
            ],
            'is_active' => ['sometimes', 'boolean'],
            'must_change_password' => ['sometimes', 'boolean'],
            'preset' => [
                Rule::prohibitedIf(fn () => $this->input('role') === UserRole::AGENCY),
                Rule::requiredIf(fn () => $this->input('role') === UserRole::STAFF && ! $isUpdate),
                'nullable',
                'string',
                Rule::in(array_keys(config('permission_presets.presets', []))),
            ],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the user full name.',
            'email.required' => 'Enter an email address.',
            'email.unique' => 'A user account with this email address already exists.',
            'password.min' => 'The password must be at least 10 characters long.',
            'partner_agency_id.required' => 'A partner agency is required for agency accounts.',
            'partner_agency_id.prohibited' => 'Internal staff and administrator accounts cannot be assigned to a partner agency.',
            'partner_agency_id.exists' => 'The selected partner agency must be valid.',
            'preset.required' => 'A permission preset is required for staff accounts.',
            'preset.prohibited' => 'Permission presets are only applicable to staff accounts.',
            'position.prohibited' => 'Agency accounts cannot hold a barangay position.',
            'position.in' => 'Select a valid barangay position.',
            'signature.mimes' => 'Signature image must be a PNG file.',
            'signature.max' => 'Signature image must not exceed 1 MB.',
        ];
    }
}
