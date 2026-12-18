<?php

namespace App\Support;

use App\Models\OrHeader;
use App\Models\OrPrintRequest;
use Illuminate\Support\Facades\DB;

/**
 * What the screen may say about a receipt's print history (the legacy
 * OrPrintPolicy and OrPrintRequestModel, read side). Requests are recorded
 * only when printing goes through URRS: the system cannot see what the
 * printer produced, so every statement here is about requests.
 */
class OrPrintHistory
{
    public static function statusLabel(string $status, string $action, string $output): string
    {
        return match ($status) {
            'failed' => 'Print request failed',
            'dialog_opened' => 'Print dialog opened',
            'document_sent' => $output === 'escp' ? 'Sent to the printer queue' : 'PDF opened for printing',
            default => $action === 'reprint' ? 'Reprint requested' : 'Print request initiated',
        };
    }

    public static function outputLabel(string $output): string
    {
        return ['pdf' => 'PDF', 'escp' => 'LX-300', 'html' => 'Print view'][$output] ?? $output;
    }

    /**
     * recorded: an attempt that did not fail is on record. unknown: none, but the
     * receipt was issued before tracking began, so it may well have been printed.
     * none: nothing recorded since tracking began.
     */
    public static function state(OrHeader $or): string
    {
        $recorded = self::forReceipt($or)->where('status', '<>', 'failed')->exists();

        if ($recorded) {
            return 'recorded';
        }

        $started = DB::table('settings')->where('setting_key', 'or_print_tracking_started')->value('setting_value');

        return ($started === null || strtotime($started) === false || $or->created_at->lt($started)) ? 'unknown' : 'none';
    }

    /**
     * Newest first. Includes requests recorded for an earlier receipt with the
     * same OR number that was deleted (its header id is then null).
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(OrHeader $or, int $limit = 10): array
    {
        return self::forReceipt($or)->orderByDesc('requested_at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (OrPrintRequest $p) => [
                'id' => $p->id,
                'requested_at' => $p->requested_at->format('m/d/Y h:i A'),
                'requested_by' => $p->requested_by,
                'output' => self::outputLabel($p->output),
                'type' => $p->action === 'reprint' ? 'Reprint' : 'Print',
                'earlier_receipt' => $p->or_header_id === null,
                'status' => self::statusLabel($p->status, $p->action, $p->output),
                'failure' => $p->status === 'failed' && $p->failure_code ? str_replace('_', ' ', $p->failure_code) : null,
            ])->all();
    }

    private static function forReceipt(OrHeader $or)
    {
        return OrPrintRequest::query()->where(fn ($q) => $q
            ->where('or_header_id', $or->id)
            ->orWhere(fn ($q) => $q->whereNull('or_header_id')->where('or_no', $or->or_no)));
    }
}
