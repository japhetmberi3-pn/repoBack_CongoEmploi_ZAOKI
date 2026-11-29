<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Journal des actions sensibles et administratives.
 * Ne jamais y consigner mots de passe, jetons ou chemins de fichiers privés.
 */
class AuditLogger
{
    private const REDACTED = ['password', 'remember_token', 'token', 'path', 'disk', 'resume_snapshot_path'];

    public static function log(string $action, ?Model $subject = null, array $old = [], array $new = [], ?string $reason = null): AuditLog
    {
        $request = request();

        return AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => Arr::except($old, self::REDACTED) ?: null,
            'new_values' => Arr::except($new, self::REDACTED) ?: null,
            'reason' => $reason,
            'ip_address' => $request?->ip(),
            'user_agent' => substr((string) $request?->userAgent(), 0, 255) ?: null,
        ]);
    }
}
