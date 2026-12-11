<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    public function log(
        string $event,
        Model|string|null $auditable = null,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
    ): AuditLog {
        $user = auth()->user();
        $auditableType = $auditable instanceof Model ? $auditable::class : (is_string($auditable) && class_exists($auditable) ? $auditable : null);
        $auditableId = $auditable instanceof Model ? $auditable->getKey() : null;

        return AuditLog::query()->create([
            'user_id' => $user?->getKey(),
            'event' => $event,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $this->redact($oldValues) ?: null,
            'new_values' => $this->redact($newValues) ?: null,
            'metadata' => $this->redact($metadata) ?: null,
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 500),
            'created_at' => now(),
        ]);
    }

    private function redact(array $values): array
    {
        $sensitive = ['password', 'password_confirmation', 'smtp_password', 'imap_password', 'token', 'secret', 'remember_token'];

        return collect($values)->map(function ($value, $key) use ($sensitive) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                return '[redacted]';
            }

            return is_array($value) ? $this->redact($value) : $value;
        })->all();
    }
}
