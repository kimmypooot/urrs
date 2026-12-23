<?php

namespace App\Services;

use App\Models\AuditEntry;
use App\Support\OfficeScope;
use App\Support\OfficeSettings;
use Illuminate\Support\Facades\DB;

/**
 * WHEN the low-number pop-up on Issue Official Receipt appears again while numbers stay low
 * (OrInventory decides WHETHER they are low). Per user and active range: the first time the
 * user opens the form while low, it appears; "OK, I understand" records the newest audit id
 * (the mark); it appears again once the receipts issued after the mark (audit 'or_create'
 * rows, by anyone in the office) reach the frequency F. F = 1 is after every receipt. The banner and the
 * dashboard notice are not pop-ups and always show. Counting audit rows means a failed or
 * abandoned issue counts for nothing and two users issuing at once are each counted once.
 */
final class OrLowAlert
{
    public const DEFAULT_FREQUENCY = 1;

    /** Missing or unreadable gives 1, the most frequent: a bad value must never silence the alert. */
    public static function parseFrequency(?string $raw): int
    {
        $raw = trim((string) $raw);

        return ($raw !== '' && ctype_digit($raw) && strlen($raw) <= 4 && (int) $raw >= 1 && (int) $raw <= 999) ? (int) $raw : self::DEFAULT_FREQUENCY;
    }

    public static function due(bool $acknowledged, ?int $issuedSince, int $frequency): bool
    {
        return ! $acknowledged || ($issuedSince !== null && $issuedSince >= max(1, $frequency));
    }

    public static function describe(int $frequency): string
    {
        return $frequency <= 1
            ? 'This alert appears after every issued receipt while numbers are low.'
            : 'This alert appears again after every '.number_format($frequency).' issued receipts while numbers are low.';
    }

    /** @return array{due:bool,mark:int,range_id:?int,frequency:int,issued_since:?int,describe:string} */
    public static function state(string $username, array $inv): array
    {
        $rangeId = $inv['range_id'] ?? null;
        $frequency = self::parseFrequency(OfficeSettings::get('low_or_alert_frequency', OfficeScope::ownerId()));
        $out = ['due' => false, 'mark' => 0, 'range_id' => $rangeId, 'frequency' => $frequency, 'issued_since' => null, 'describe' => self::describe($frequency)];

        if ($rangeId === null) {
            return $out;
        }
        if (in_array($inv['status'], [OrInventory::OK, OrInventory::UNLIMITED], true)) {
            DB::table('or_low_alert_acks')->where('range_id', $rangeId)->delete(); // the next low phase starts a new cycle
        }
        if ($inv['status'] !== OrInventory::LOW) {
            return $out;
        }

        $out['mark'] = (int) DB::table('audit_log')->max('id');
        $ack = DB::table('or_low_alert_acks')->where('username', $username)->where('range_id', $rangeId)->value('audit_mark');
        if ($ack !== null) {
            $out['issued_since'] = DB::table('audit_log')->where('id', '>', (int) $ack)->where('event_type', 'or_create')
                // The office's own; entries made before they named their office still count.
                ->when(AuditEntry::namesOffice(), fn ($q) => $q->where(fn ($w) => $w->where('office_id', OfficeScope::ownerId())->orWhereNull('office_id')))->count();
        }
        $out['due'] = self::due($ack !== null, $out['issued_since'], $frequency);

        return $out;
    }

    /**
     * "OK, I understand". Records the mark the alert was shown with, never beyond the newest audit
     * row, and never moves a later mark back (another tab). Only for the active range.
     *
     * @return string 'ok' or 'stale' (the range is no longer the active one)
     */
    public static function acknowledge(string $username, int $rangeId, int $mark, ?int $remaining): string
    {
        $active = OfficeScope::own('or_number_ranges')->where('is_active', 1)->orderBy('id')->value('id');
        if ($active === null || (int) $active !== $rangeId) {
            return 'stale';
        }
        $mark = max(0, min($mark, (int) DB::table('audit_log')->max('id')));

        DB::statement(
            'INSERT INTO or_low_alert_acks (username, range_id, audit_mark, remaining) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                remaining = IF(VALUES(audit_mark) >= audit_mark, VALUES(remaining), remaining),
                acknowledged_at = IF(VALUES(audit_mark) >= audit_mark, CURRENT_TIMESTAMP, acknowledged_at),
                audit_mark = GREATEST(audit_mark, VALUES(audit_mark))',
            [$username, $rangeId, $mark, $remaining]
        );
        DB::table('or_low_alert_acks')->where('username', $username)->where('range_id', '<>', $rangeId)->delete();

        return 'ok';
    }
}
