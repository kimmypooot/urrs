<?php

namespace App\Models;

use App\Support\OfficeScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * The receipting audit trail (the previous URRS's `audit_log`): who did what to
 * which record, with the before and after as JSON. Append-only.
 */
class AuditEntry extends Model
{
    protected $table = 'audit_log';

    public const UPDATED_AT = null;

    /** The tables whose records belong to one office. What is not here (funds, codes, users, backups) is shared by all. */
    private const OFFICE_TABLES = ['or_headers', 'or_number_ranges', 'collection_deposits', 'collection_remarks', 'raaf_reports', 'signatories', 'legacy_import_batches'];

    /** Whether entries can name their office: not until the migration has run, nor after restoring a backup from before it. Entries are kept either way. */
    public static function namesOffice(): bool
    {
        return Schema::hasColumn('audit_log', 'office_id');
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  int|false|null  $office  the office whose record this is, null for every office's; left out, the office this request saves for when the record is an office's own
     */
    public static function record(string $event, ?string $table, ?string $key, ?array $old, ?array $new, string $by, ?string $notes = null, int|false|null $office = false): void
    {
        // Saved for an office other than the person's own: the entry names it.
        if ($other = OfficeScope::savingForOther()) {
            $suffix = "(for {$other})";
            $notes = trim(mb_substr((string) $notes, 0, 254 - mb_strlen($suffix)).' '.$suffix);
        }

        if ($office === false) {
            $office = in_array($table, self::OFFICE_TABLES, true) || str_starts_with($event, 'dcar_') ? OfficeScope::ownerId() : null;
        }

        static::forceCreate((self::namesOffice() ? ['office_id' => $office] : []) + [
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
