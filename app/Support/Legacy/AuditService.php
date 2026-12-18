<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Models\AuditEntry;

/** The old AuditService::log() signature, writing through the audit_log helper. */
final class AuditService
{
    public function log(string $event, string $table, string $key, mixed $old = null, mixed $new = null, ?string $notes = null): void
    {
        AuditEntry::record($event, $table, $key, $old, $new, auth()->user()?->username ?? 'system', $notes);
    }
}
