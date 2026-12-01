<?php

namespace App\Http\Requests\Admin;

use App\Models\DocumentTypeSignatory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DocumentTypeRequest extends FormRequest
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
        $isStore = $this->isMethod('POST');
        $allowedRoles = array_keys(DocumentTypeSignatory::ROLES);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'roles' => ['nullable'],
            'roles.*' => ['string', Rule::in($allowedRoles)],
            'role' => ['nullable', 'string', Rule::in($allowedRoles)],
            'body_template' => ['nullable', 'string', 'max:5000'],
        ];

        if ($isStore) {
            $rules['key'] = [
                'nullable',
                'string',
                'max:80',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('document_types', 'key'),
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
            'key.regex' => 'Document key must start with a lowercase letter and contain only lowercase letters, numbers, and underscores.',
            'key.unique' => 'That document type key already exists.',
        ];
    }
}
