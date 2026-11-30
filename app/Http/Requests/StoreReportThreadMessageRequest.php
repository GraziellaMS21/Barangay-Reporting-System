<?php

namespace App\Http\Requests;

use App\Support\AssignmentWorkspace;
use Illuminate\Foundation\Http\FormRequest;

class StoreReportThreadMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && AssignmentWorkspace::canCoordinate($user)
            && (! AssignmentWorkspace::appliesTo($user) || (int) $this->route('report')->assigned_to === (int) $user->id);
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'mimes:'.config('reports.proof_photos.mimes'), 'max:'.config('reports.proof_photos.max_size_kb')],
        ];
    }
}
