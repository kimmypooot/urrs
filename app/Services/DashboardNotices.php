<?php

namespace App\Services;

use App\Enums\Permission as P;
use App\Enums\UserRole;
use App\Services\Backup\Backups;
use App\Support\OfficeScope;

/**
 * What the dashboard calls attention to. A notice appears only when the records
 * call for it, only to whoever it concerns, and carries a word as well as a
 * colour. Its button is left out for someone who may not open the page.
 */
final class DashboardNotices
{
    /**
     * @param  ?array{total:float,collected:float,variance:float,status:string}  $deposits  the period's, or null when not permitted
     * @return list<array{level:string,tag:string,title:string,message:string,href:?string,action:?string}>
     */
    public static function for(UserRole $role, ?array $deposits): array
    {
        return [
            ...($role->can(P::Backup) ? array_map(fn (array $a) => self::notice($a['level'], $a['title'], $a['message'], '/backup/automated', 'Open Automated Backups'), Backups::dashboardAlerts()) : []),
            ...self::receiptNumbers($role),
            ...self::deletions($role),
            ...($deposits !== null ? self::depositVariance($deposits) : []),
        ];
    }

    /** @return list<array<string,?string>> */
    private static function receiptNumbers(UserRole $role): array
    {
        if (! $role->can(P::OrIssue) && ! $role->can(P::OrRanges)) {
            return [];
        }

        $inventory = OrInventory::snapshot();
        $out = [];
        if ($message = OrInventory::message($inventory)) {
            $out[] = self::notice($message['level'], $message['title'], $message['text'], ...($role->can(P::OrRanges) ? ['/maintenance/or-ranges', 'Manage OR ranges'] : []));
        }
        // A threshold that cannot be read turns the low warning off, so say so to whoever can correct it.
        if (! $inventory['threshold_valid'] && $role->can(P::Settings)) {
            $out[] = self::notice('warning', 'Low OR number alert is not working', 'The Low OR Number Alert Threshold is "'.$inventory['threshold_raw'].'", which is not a whole number from 1 to 999. Correct it in System Settings.', '/settings', 'Open System Settings');
        }

        return $out;
    }

    /** @return list<array<string,?string>> */
    private static function deletions(UserRole $role): array
    {
        $user = OfficeScope::user();
        $n = $user && $role->can(P::OrDelete) ? OrDeletions::waitingFor($user) : 0;

        return $n === 0 ? [] : [self::notice('warning', $n.' OR deletion'.($n === 1 ? '' : 's').' waiting for your approval', 'A receipt of a used-up OR number range is deleted only when a bonded officer approves.', '/or/deleted', 'Open Deleted Receipts')];
    }

    /** @return list<array<string,?string>> */
    private static function depositVariance(array $deposits): array
    {
        if ($deposits['status'] === DepositVariance::BALANCED) {
            return [];
        }

        $over = $deposits['status'] === DepositVariance::OVER;

        return [self::notice(
            $over ? 'info' : 'warning',
            ($over ? 'Over-deposit of ' : 'Under-deposit of ').DepositVariance::money($deposits['variance']).' this period',
            'Collections '.DepositVariance::money($deposits['collected']).' against deposits '.DepositVariance::money($deposits['total']).'. Review the Collections and Deposits report.',
            '/deposits', 'Open Collections & Deposits'
        )];
    }

    /** @return array{level:string,tag:string,title:string,message:string,href:?string,action:?string} */
    private static function notice(string $level, string $title, string $message, ?string $href = null, ?string $action = null): array
    {
        $tag = match ($level) {
            'danger' => 'Action needed',
            'warning' => 'Attention',
            default => 'Notice',
        };

        return compact('level', 'tag', 'title', 'message', 'href', 'action');
    }
}
