<?php

namespace App\Models;

use App\Support\OfficeScope;
use Illuminate\Database\Eloquent\Model;

/**
 * The receipting audit trail (the previous URRS's `audit_log`): who did what to
 * which record, with the before and after as JSON. Append-only.
 */
class AuditEntry extends Model
{
    protected $table = 'audit_log';

    public const UPDATED_AT = null;

    /** @param array<string, mixed>|null $old @param array<string, mixed>|null $new */
    public static function record(string $event, ?string $table, ?string $key, ?array $old, ?array $new, string $by, ?string $notes = null): void
    {
        // Saved for an office other than the person's own: the entry names it.
        if ($office = OfficeScope::savingForOther()) {
            $suffix = "(for {$office})";
            $notes = trim(mb_substr((string) $notes, 0, 254 - mb_strlen($suffix)).' '.$suffix);
        }

        static::forceCreate([
            'event_type' => $event,
            'table_name' => $table,
            'record_key' => $key,
            'old_value' => $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
            'new_value' => $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
            'username' => $by,
            'ip_address' => request()->ip(),
            'notes' => $notes,
        ]);
    }
}
