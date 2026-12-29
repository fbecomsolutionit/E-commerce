<?php

namespace App\Domain\Access;

use App\Domain\Access\Models\AuditLog;
use App\Domain\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

/** Records sensitive admin actions. Secrets are redacted before storage. */
class AuditLogger
{
    private const REDACT = ['password', 'secret', 'token', 'api_key', 'app_key', 'key', 'signature', 'two_factor'];

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function log(string $action, ?Model $subject = null, array $old = [], array $new = []): AuditLog
    {
        return AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old === [] ? null : $this->redact($old),
            'new_values' => $new === [] ? null : $this->redact($new),
            'ip' => Request::ip(),
            'user_agent' => Str::limit((string) Request::userAgent(), 250, ''),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $values  (nested lists have integer keys)
     * @return array<array-key, mixed>
     */
    private function redact(array $values): array
    {
        foreach ($values as $k => $v) {
            if (is_array($v)) {
                $values[$k] = $this->redact($v);
            } elseif (is_string($k) && Str::contains(Str::lower($k), self::REDACT)) {
                $values[$k] = '[redacted]';
            } elseif (is_string($v) && is_string($k) && Str::contains(Str::lower($k), 'phone')) {
                // Defence in depth: a phone number must never reach the audit log in
                // full, even if a call site forgets to mask it (the log is readable
                // by staff without the view-phone permission).
                $values[$k] = Phone::mask($v);
            } elseif (is_string($v) && $k === 'value' && ($values['type'] ?? null) === 'phone') {
                // A blocklist entry's value is a phone when its sibling type says so.
                $values[$k] = Phone::mask($v);
            }
        }

        return $values;
    }
}
