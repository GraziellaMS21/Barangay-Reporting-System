<?php

namespace App\Http\Requests\Admin\People;

use App\Models\User;
use App\Support\BarangayPosition;
use App\Support\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSignatoriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('settings.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'assignments' => ['required', 'array'],
            'assignments.*' => ['array'],
            'assignments.*.*' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $str = (string) $value;
                    if (str_starts_with($str, 'user:')) {
                        $userId = (int) substr($str, 5);
                        if ($userId <= 0 || ! User::query()->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])->where('id', $userId)->exists()) {
                            $fail('The selected signatory user account is invalid.');
                        }

                        return;
                    }

                    if (str_starts_with($str, 'pos:')) {
                        $posCode = substr($str, 4);
                        if (! BarangayPosition::isValid($posCode)) {
                            $fail('The selected signatory position is invalid.');
                        }

                        return;
                    }

                    if (ctype_digit($str)) {
                        $userId = (int) $str;
                        if (! User::query()->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])->where('id', $userId)->exists()) {
                            $fail('The selected signatory user account is invalid.');
                        }

                        return;
                    }

                    if (! BarangayPosition::isValid($str)) {
                        $fail('The selected signatory value must be a valid user account or barangay position.');
                    }
                },
            ],
            'confirm_all' => ['sometimes', 'boolean'],
        ];
    }
}
