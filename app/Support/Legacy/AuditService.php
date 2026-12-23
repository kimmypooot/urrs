<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Models\AuditEntry;
use Illuminate\Support\Facades\DB;

/** The old AuditService::log() signature, writing through the audit_log helper. */
final class AuditService
{
    public function log(string $event, string $table, string $key, mixed $old = null, mixed $new = null, ?string $notes = null): void
    {
        // The batch's own office: someone who sees every office can work on another's.
        $office = $table === 'legacy_import_batches' ? DB::table($table)->where('batch_code', $key)->value('office_id') : null;
        AuditEntry::record($event, $table, $key, $old, $new, auth()->user()?->username ?? 'system', $notes, $office);
    }
}
