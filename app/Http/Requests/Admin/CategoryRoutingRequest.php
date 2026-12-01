<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CategoryRoutingRequest extends FormRequest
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
        $category = $this->route('category');
        $categoryId = is_object($category) ? $category->id : $category;

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($categoryId)],
            'handling_mode' => ['required', 'string', Rule::in(['internal', 'external'])],
            'default_assignee_id' => ['nullable'],
            'partner_agency_id' => ['nullable', 'integer', Rule::exists('partner_agencies', 'id')->where('is_active', true)],
            'risk_weight' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $mode = $this->input('handling_mode', 'internal');
            if ($mode === 'internal') {
                $assignee = (string) $this->input('default_assignee_id', '');
                if ($assignee === '') {
                    $v->errors()->add('default_assignee_id', 'Select a default staff assignee or choose Manual pick on triage.');
                } elseif ($assignee !== 'manual_pick') {
                    $exists = User::query()->where('id', (int) $assignee)->where('is_active', true)->exists();
                    if (! $exists) {
                        $v->errors()->add('default_assignee_id', 'Selected staff assignee must be an active user.');
                    }
                }
            } elseif ($mode === 'external') {
                if (empty($this->input('partner_agency_id'))) {
                    $v->errors()->add('partner_agency_id', 'Select an active partner agency for external routing.');
                }
            }
        });
    }
}
