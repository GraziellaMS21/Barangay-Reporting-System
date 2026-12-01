<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PositionRequest extends FormRequest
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
        $presetKeys = array_keys(config('permission_presets.presets', []));
        $isStore = $this->isMethod('POST');

        $rules = [
            'label' => ['required', 'string', 'max:255'],
            'default_preset' => ['nullable', 'string', Rule::in($presetKeys)],
        ];

        if ($isStore) {
            $rules['key'] = [
                'nullable',
                'string',
                'max:80',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('positions', 'key'),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.regex' => 'Position key must start with a lowercase letter and contain only lowercase letters, numbers, and underscores.',
            'key.unique' => 'That position key already exists.',
        ];
    }
}
