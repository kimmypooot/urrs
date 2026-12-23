<?php

namespace App\Services;

use App\Exceptions\OrPrintRefused;
use App\Models\OrHeader;
use App\Models\OrPrintRequest;
use App\Support\OfficeSettings;
use App\Support\OrPrintHistory;
use Illuminate\Support\Facades\DB;

/**
 * Print requests (the legacy verified print flow). Every print is a recorded
 * request under a unique id, made against the receipt's database id AND the OR
 * number the person saw: a mismatch means the screen is out of date and nothing
 * prints. A receipt with a recorded attempt asks for confirmation first. The
 * statuses say how far the request went inside URRS: the system cannot see the paper.
 */
final class OrPrints
{
    public const OUTPUTS = ['pdf', 'escp'];

    public const CONFIRM_SETTING = 'or_print_confirm';

    /** A request older than this is not honoured by the LX-300 link (the page that made it is long gone). */
    public const EXPIRES_AFTER_SECONDS = 600;

    public static function isValidUid(string $uid): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}$/', $uid);
    }

    /** The office's OR Pre-Print Confirmation setting. Only an explicit "0" turns the preview off. */
    public static function confirmBeforePrint(?int $office): bool
    {
        return trim((string) OfficeSettings::get(self::CONFIRM_SETTING, $office)) !== '0';
    }

    /** @return array<string, mixed> history as the page needs it */
    public static function summary(OrHeader $or): array
    {
        [$own, $deleted, $last] = self::counts($or->id, $or->or_no);
        $started = DB::table('settings')->where('setting_key', 'or_print_tracking_started')->value('setting_value');

        return [
            'state' => OrPrintHistory::state($or),
            'recorded' => $own + $deleted > 0,
            'attempts' => $own,
            'deleted_attempts' => $deleted,
            'tracking_started' => $started && strtotime($started) ? date('M j, Y', strtotime($started)) : null,
            'last' => $last ? [
                'at' => $last->requested_at->format('m/d/Y h:i A'),
                'label' => OrPrintHistory::statusLabel($last->status, $last->action, $last->output),
                'output' => OrPrintHistory::outputLabel($last->output),
                'by' => $last->requested_by,
                'other_receipt' => $last->or_header_id === null,
            ] : null,
        ];
    }

    /**
     * Records a request, or returns the one already recorded under this id.
     *
     * @return array{row: OrPrintRequest, created: bool}
     *
     * @throws OrPrintRefused
     */
    public static function begin(int $headerId, string $expectedOrNo, string $uid, string $output, string $user, bool $reprintConfirmed, ?string $ip): array
    {
        if (! self::isValidUid($uid) || ! in_array($output, self::OUTPUTS, true)) {
            throw new OrPrintRefused('mismatch', 'The print request was not valid. Nothing was printed.');
        }

        return DB::transaction(function () use ($headerId, $expectedOrNo, $uid, $output, $user, $reprintConfirmed, $ip) {
            $or = OrHeader::whereKey($headerId)->lockForUpdate()->first()
                ?? throw new OrPrintRefused('not_found', 'This Official Receipt no longer exists. Nothing was printed.');
            if ($or->or_no !== $expectedOrNo) {
                throw new OrPrintRefused('mismatch', "The receipt on your screen (OR No. {$expectedOrNo}) does not match the saved record (OR No. {$or->or_no}). Nothing was printed. Reload the page and check the receipt.");
            }

            if ($existing = OrPrintRequest::where('request_uid', $uid)->lockForUpdate()->first()) {
                if ((int) $existing->or_header_id !== $headerId || strcasecmp($existing->requested_by, $user) !== 0 || $existing->output !== $output) {
                    throw new OrPrintRefused('mismatch', 'This print request belongs to another receipt. Nothing was printed.');
                }

                return ['row' => $existing, 'created' => false];
            }

            [$own, $deleted] = self::counts($headerId, $or->or_no);
            if ($own + $deleted > 0 && ! $reprintConfirmed) {
                throw new OrPrintRefused('needs_confirmation', "OR No. {$or->or_no} has a previously recorded print attempt.", self::summary($or));
            }

            $row = OrPrintRequest::create([
                'request_uid' => $uid,
                'or_header_id' => $headerId,
                'or_no' => $or->or_no,
                'action' => $own + $deleted > 0 ? 'reprint' : 'print',
                'output' => $output,
                'status' => 'initiated',
                'requested_by' => $user,
                'requested_at' => now(),
                'client_ip' => $ip,
            ]);

            return ['row' => $row, 'created' => true];
        });
    }

    /**
     * The request a document link carries, checked against this receipt, this
     * user and this output. A message when it does not match.
     */
    public static function forDocument(OrHeader $or, string $uid, string $output, string $user): OrPrintRequest|string
    {
        $row = self::isValidUid($uid) ? OrPrintRequest::where('request_uid', $uid)->first() : null;

        return $row && (int) $row->or_header_id === $or->id && $row->or_no === $or->or_no && $row->output === $output && strcasecmp($row->requested_by, $user) === 0
            ? $row
            : "This print link does not belong to OR No. {$or->or_no}. Nothing was printed. Close this tab, open the receipt and use Print again.";
    }

    public static function markSent(OrPrintRequest $request): void
    {
        OrPrintRequest::where('id', $request->id)->where('status', 'initiated')->update(['status' => 'document_sent', 'document_sent_at' => now()]);
    }

    public static function markFailed(OrPrintRequest $request, string $code): void
    {
        OrPrintRequest::where('id', $request->id)->where('status', 'initiated')
            ->update(['status' => 'failed', 'failed_at' => now(), 'failure_code' => substr(preg_replace('/[^a-z0-9_]/', '', strtolower($code)), 0, 40)]);
    }

    /** @return array{0:int,1:int,2:?OrPrintRequest} attempts on this receipt, on an earlier receipt with this number that was deleted, the latest */
    private static function counts(int $headerId, string $orNo): array
    {
        $rows = OrPrintRequest::where('status', '<>', 'failed')
            ->where(fn ($q) => $q->where('or_header_id', $headerId)->orWhere(fn ($q) => $q->whereNull('or_header_id')->where('or_no', $orNo)));

        return [
            (clone $rows)->where('or_header_id', $headerId)->count(),
            (clone $rows)->whereNull('or_header_id')->count(),
            (clone $rows)->orderByDesc('requested_at')->orderByDesc('id')->first(),
        ];
    }
}
