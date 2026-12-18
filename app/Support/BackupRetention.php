<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * Decides which backups may be deleted. Pure: it deletes nothing itself.
 *
 * Only a backup confirmed good can ever be chosen, the newest good backups are
 * always kept, and a successful Google Drive upload plays no part in the choice.
 */
final class BackupRetention
{
    public const MIN_KEEP = 3;

    /**
     * @param  list<array<string,mixed>>  $jobs  rows from backup_jobs
     * @return array<int,string> job id => reason
     */
    public static function select(array $jobs, DateTimeImmutable $now, array $policy): array
    {
        if (empty($policy['enabled'])) {
            return [];
        }
        $good = array_values(array_filter($jobs, [self::class, 'isKnownGood']));
        usort($good, fn ($a, $b) => strcmp((string) $b['finished_at'], (string) $a['finished_at']));

        $keep = max(self::MIN_KEEP, (int) ($policy['keep_min'] ?? self::MIN_KEEP));
        $months = max(1, (int) ($policy['scheduled_months'] ?? 60));
        $days = max(1, (int) ($policy['manual_days'] ?? 180));
        $oldScheduled = $now->modify("-{$months} months")->format('Y-m-d');
        $oldManual = $now->modify("-{$days} days")->format('Y-m-d');
        $dailyDays = max(1, (int) ($policy['daily_days'] ?? 30));
        $oldDaily = $now->modify("-{$dailyDays} days")->format('Y-m-d');

        $out = [];
        foreach (array_slice($good, $keep) as $j) {
            if ($j['trigger_type'] === BackupSchedule::DAILY) {
                if ((string) $j['cutoff_date'] < $oldDaily) {
                    $out[(int) $j['id']] = "Daily backup older than {$dailyDays} days";
                }

                continue;
            }
            $manual = $j['trigger_type'] === BackupSchedule::MANUAL;
            if ((string) $j['cutoff_date'] < ($manual ? $oldManual : $oldScheduled)) {
                $out[(int) $j['id']] = $manual
                    ? "Manual backup older than {$days} days"
                    : "Scheduled backup older than {$months} months";
            }
        }

        return $out;
    }

    public static function isKnownGood(array $j): bool
    {
        return $j['generation_status'] === 'success'
            && in_array($j['verification_status'], ['file_checked', 'restore_verified'], true)
            && empty($j['deleted_at'])
            && ! empty($j['filename']);
    }
}
