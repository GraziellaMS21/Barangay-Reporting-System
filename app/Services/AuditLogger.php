<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Wrap the existing audit mechanism.
     */
    public function log(?User $by, string $action, Model|string $subject, array $old = [], array $new = [], ?string $reason = null, ?string $role = null): void
    {
        $modelName = is_string($subject) ? $subject : get_class($subject);
        $modelId = ($subject instanceof Model) ? $subject->getKey() : null;

        $resolvedRole = $role ?? ($by ? ($by->personnel?->position?->name ?? ($by->role ? (is_object($by->role) && enum_exists(get_class($by->role)) ? $by->role->value : (string) $by->role) : 'staff')) : 'system');
        $resolvedReason = $reason ?? ($new['reason'] ?? ($old['reason'] ?? null));

        AuditLog::create([
            'user_id' => $by?->id,
            'role' => $resolvedRole,
            'action' => $action,
            'model' => $modelName,
            'model_id' => $modelId,
            'old_values' => empty($old) ? null : $old,
            'new_values' => empty($new) ? null : $new,
            'reason' => $resolvedReason,
        ]);
    }
}
