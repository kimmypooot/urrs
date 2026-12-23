<?php

namespace App\Services;

use App\Exceptions\OrRefused;
use App\Exceptions\ReceiptReported;
use App\Models\AuditEntry;
use App\Models\Fund;
use App\Models\LegacyImportRecord;
use App\Models\OrHeader;
use App\Models\User;
use App\Support\OfficeScope;
use App\Support\OrDescription;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What may be done to an issued receipt. Each action re-reads the receipt under
 * a lock, so two people acting on the same one are decided one after the other,
 * and writes its audit entry in the same transaction: nothing changes unrecorded.
 */
class OrService
{
    /** The details each mode of payment needs, by trans_type. */
    public const PAYMENT_DETAILS = [
        2 => ['chk_bank' => 'Drawee Bank', 'chk_no' => 'Check Number', 'chk_date' => 'Check Date'],
        3 => ['mo_no' => 'MO Number', 'mo_date' => 'MO Date'],
        4 => ['lddap_no' => 'LDDAP Number', 'lddap_date' => 'LDDAP Date'],
        5 => ['eft_source' => 'EFT Source', 'eft_ref_no' => 'EFT Reference Number', 'eft_date' => 'EFT Date'],
    ];

    private const REPORTED_NOTE = 'Already reported.';

    /** What the audit trail keeps of an edited or deleted receipt, and what each part is called there. */
    private const RECORDED = [
        'or_no' => 'OR number', 'or_date' => 'date', 'fund_no' => 'fund', 'payor' => 'payor', 'col_off' => 'collecting officer',
        'payment' => 'mode of payment', 'payment_details' => 'payment details', 'total' => 'total', 'items' => 'lines', 'payees' => 'participants',
    ];

    /**
     * Cancelled: the physical receipt was issued and then voided. The number is
     * used up and never reused; the record stays.
     */
    public function cancel(OrHeader $or, string $reason, string $by): void
    {
        DB::transaction(function () use ($or, $reason, $by) {
            $or = $this->lock($or);

            if ($or->is_cancelled) {
                throw new OrRefused('This OR is already cancelled.');
            }
            if ($or->is_deleted) {
                throw new OrRefused('This OR has been deleted.');
            }

            $or->forceFill(['is_cancelled' => 1, 'cancelled_at' => now(), 'cancelled_by' => $by, 'cancel_reason' => $reason])->save();
            $or->items()->update(['is_cancelled' => 1]);

            $reported = $this->reportsOf($or);
            AuditEntry::record('or_cancel', 'or_headers', $or->or_no, ['is_cancelled' => 0], ['is_cancelled' => 1, 'reason' => $reason] + $this->reportedDetail($reported), $by, $reported ? self::REPORTED_NOTE : null, $or->office_id);
        });
    }

    /**
     * Deleted: the physical receipt was never issued. The receipt and its lines
     * are removed and the OR number goes back to the recycled pool for the next
     * receipt. Returns the number. A receipt of a used-up range needs `$approval` (OrDeletions).
     *
     * @param  array{requested_by: string, approved_by: string, self_approved: bool, remarks: string}|array{}  $approval
     */
    public function delete(OrHeader $or, string $reason, string $by, array $approval = []): string
    {
        return DB::transaction(function () use ($or, $reason, $by, $approval) {
            $or = $this->lock($or);

            if ($or->is_cancelled) {
                throw new OrRefused('A cancelled OR cannot be deleted.');
            }
            if (! $approval && OrDeletions::needsApproval($or)) {
                throw new OrRefused("OR {$or->or_no} belongs to a used-up OR number range, so deleting it needs a bonded officer's approval. Nothing was changed.");
            }

            $orNo = $or->or_no;
            $before = $this->snapshot($or);
            $reported = $this->reportsOf($or);

            $or->items()->delete();
            $or->delete();
            LostReceipts::release($orNo, $or->office_id);

            $pool = DB::table('recycled_or_numbers')->where('office_id', $or->office_id)->where('or_no', $orNo);
            $pool->exists()
                ? $pool->update(['recycled_at' => now(), 'recycled_by' => $by])
                : DB::table('recycled_or_numbers')->insert(['or_no' => $orNo, 'office_id' => $or->office_id, 'range_id' => DB::table('or_number_ranges')->where('office_id', $or->office_id)->where('is_active', 1)->value('id'), 'recycled_at' => now(), 'recycled_by' => $by]);

            AuditEntry::record('or_delete', 'or_headers', $orNo, $before, ['deleted_by' => $by, 'reason' => $reason] + $approval + $this->reportedDetail($reported), $by,
                implode(' ', array_filter([($approval['self_approved'] ?? false) ? 'Self-approved: the officer who approved also asked for it.' : null, $reported ? self::REPORTED_NOTE : null])) ?: null, $or->office_id);

            return $orNo;
        });
    }

    /**
     * Issues a new receipt: takes the next OR number (or the one the person
     * typed) and saves the receipt, its lines and names, in one transaction, so
     * a failure leaves the number where it was. `$in` is the validated form.
     *
     * A form makes one receipt: sent again (its reply was lost, or it was sent
     * twice at once), it returns the receipt it made, not `wasRecentlyCreated`.
     *
     * @param  array<string, mixed>  $in
     */
    public function issue(array $in, User $by): OrHeader
    {
        $form = self::knowsForms() ? ($in['request_uid'] ?? null) : null;

        if ($made = $this->madeFrom($form, $by)) {
            return $made;
        }
        try {
            return $this->issueNew($in, $by, $form);
        } catch (OrRefused|UniqueConstraintViolationException $e) {
            // Refused because its twin was saved in between: that receipt is the answer.
            return $this->madeFrom($form, $by) ?? throw $e;
        }
    }

    /** Why nothing can be issued until an office is settled, or null. A receipt with none would be in no office's reports. */
    public static function needsOffice(): ?string
    {
        return match (true) {
            OfficeScope::ownerId() !== null => null,
            OfficeScope::seesAllOffices() => 'Choose the office this receipt is issued for.',
            default => 'Your account is not placed in an office, so it cannot issue receipts. Ask an administrator to set your unit in IMIS.',
        };
    }

    /** Whether a form sent twice is recognised: not until the migration has run, nor after restoring a backup from before it. Receipts are issued either way. */
    public static function knowsForms(): bool
    {
        return Schema::hasColumn('or_headers', 'request_uid');
    }

    /** The receipt this person's issue form already made, whichever office it is of; null when it made none. */
    private function madeFrom(?string $form, User $by): ?OrHeader
    {
        $or = $form === null ? null : OrHeader::withoutGlobalScopes()->where('request_uid', $form)->where('created_by', $by->username)->first();
        if ($or?->is_deleted) {
            throw new OrRefused("This form was already issued as OR #{$or->or_no}, which was then deleted. Nothing was saved. To issue a new receipt, close this form and open a new one.");
        }

        return $or;
    }

    /** @param  array<string, mixed>  $in */
    private function issueNew(array $in, User $by, ?string $form): OrHeader
    {
        if ($why = self::needsOffice()) {
            throw new OrRefused($why);
        }
        $fundNo = (string) $in['fund_no'];
        $fund = Fund::find($fundNo) ?? throw new OrRefused('Invalid fund selected.');
        // Read now, not from what the form showed: a fund removed from the office after the form opened is refused here.
        if ($why = OfficeFunds::refusal(OfficeFunds::forUser($by), $fundNo)) {
            throw new OrRefused($why);
        }

        $f = $this->prepared($in);
        $items = AdditionalFees::forIssue($f['items'], $fundNo);
        if ($why = PresetFeeCopies::refusal($f['lines'], count($f['names']), $fundNo)) {
            throw new OrRefused($why);
        }

        $manual = trim((string) ($in['or_no'] ?? ''));
        $today = now()->toDateString();

        $or = $this->savingNumber(function () use ($in, $by, $form, $f, $items, $fund, $manual, $today) {
            // Inside the transaction, so a concurrent issue cannot take the same number between the check and the insert.
            $claim = $manual !== '' ? OrNumbers::claim($manual) : null;
            if ($claim) {
                $orNo = $claim['or_no'];
                LostReceipts::guard($orNo, OfficeScope::ownerId(), round(array_sum(array_column($items, 'amount')), 2));
            } else {
                $orNo = OrNumbers::allocate() ?? throw new OrRefused('No OR number is available: there is no active OR number range, or it is used up. Set one under Maintenance, OR Number Ranges.');
            }

            $or = OrHeader::forceCreate([
                'or_no' => $orNo,
                'office_id' => OfficeScope::ownerId(),
                'or_date' => $in['or_date'],
                'or_date_original' => $today,
                'or_date_modified' => $in['or_date'] !== $today,
                'agency' => $this->agency(),
                'payor' => $f['payor'],
                'col_off' => $f['col_off'],
                'fund_no' => $fund->fund_no,
                'fund_desc' => $fund->fund_desc,
                'trans_type' => $f['mode'],
                'total' => round(array_sum(array_column($items, 'amount')), 2),
                'created_by' => $by->username,
            ] + ($form === null ? [] : ['request_uid' => $form]) + $f['details']);

            $this->writeLines($or, $items, $f['names']);

            if ($claim && $claim['manual']) {
                $this->recordNumberChange($or, $claim['assigned'], 'issued with a number typed by hand', $by);
            }

            return $or;
        });

        // After the commit on purpose: failing to write the audit entry must not undo a valid receipt.
        try {
            AuditEntry::record('or_create', 'or_headers', $or->or_no, null, ['payor' => $or->payor, 'total' => $or->total, 'fund' => $or->fund_no, 'payees' => count($f['names'])]
                // An administrator issuing for another office is on the record, with the office named.
                + (($office = OfficeScope::ownerId()) !== $by->office_id ? ['issued_for_office' => (string) DB::table('offices')->where('id', $office)->value('office_name'), 'issued_by_administrator' => $by->username] : []), $by->username);
        } catch (\Throwable $e) {
            report($e);
        }

        return $or;
    }

    /**
     * Saves an edited receipt: header, payment details, lines and participant
     * names, replaced together or not at all. `$in` is the validated form.
     * Each rule below is refused with a message written for the person; the
     * receipt keeps its own fund even if that fund is no longer active for the
     * office, and only a change TO another fund must be allowed.
     *
     * @param  array<string, mixed>  $in
     */
    public function update(OrHeader $or, array $in, User $by): string
    {
        return $this->savingNumber(function () use ($or, $in, $by) {
            $or = $this->lock($or);

            if ($or->is_cancelled) {
                throw new OrRefused('A cancelled OR cannot be edited.');
            }

            $orNo = trim($in['or_no']);
            if ($orNo !== $or->or_no && OrHeader::ofOffice($or->office_id)->where('or_no', $orNo)->exists()) {
                throw new OrRefused("OR number {$orNo} already exists. Use a different number.");
            }
            if ($orNo !== $or->or_no) {
                OrNumbers::reuse($orNo, $or->office_id);
            }

            $f = $this->prepared($in);

            $fundNo = (string) $in['fund_no'];
            $fund = Fund::find($fundNo) ?? throw new OrRefused('Invalid fund selected.');
            if ($fundNo !== (string) $or->fund_no && ($why = OfficeFunds::refusal(OfficeFunds::forUser($by), $fundNo))) {
                throw new OrRefused($why);
            }

            $items = AdditionalFees::forEdit($f['items'], $fundNo);

            $kept = $or->items()->get(['code', 'amount'])->map(fn ($k) => ['code' => $k->code, 'amount' => (float) $k->amount])->all();
            if ($why = PresetFeeCopies::refusal($f['lines'], count($f['names']), $fundNo, $kept, $or->payees()->count())) {
                throw new OrRefused($why);
            }

            // Last of the checks: nobody confirms this only to be refused for something else.
            $reported = array_values(array_unique([...$this->reportsOf($or), ...ReportedReceipt::reports($or->office_id, $in['or_date'], $fundNo)]));
            if ($reported && empty($in['confirm_reported'])) {
                throw new ReceiptReported($reported);
            }

            $before = $this->snapshot($or);
            $orNoBefore = $or->or_no;

            $or->forceFill([
                'or_no' => $orNo,
                'or_date' => $in['or_date'],
                'or_date_modified' => $in['or_date'] !== $or->or_date_original->toDateString(),
                'agency' => $this->agency(),
                'payor' => $f['payor'],
                'col_off' => $f['col_off'],
                'fund_no' => $fundNo,
                'fund_desc' => $fund->fund_desc,
                'trans_type' => $f['mode'],
                'total' => round(array_sum(array_column($items, 'amount')), 2),
            ] + $f['details'])->save();

            $or->items()->delete();
            $or->payees()->delete();
            $this->writeLines($or, $items, $f['names']);

            if ($orNo !== $orNoBefore) {
                $this->recordNumberChange($or, $orNoBefore, 'number of an issued receipt changed', $by);
            }
            $after = $this->snapshot($or);
            $changed = array_keys(array_filter(self::RECORDED, fn ($key) => $before[$key] !== $after[$key], ARRAY_FILTER_USE_KEY));
            AuditEntry::record('or_edit', 'or_headers', $orNo, $before, $after + ['updated_by' => $by->username] + $this->reportedDetail($reported), $by->username,
                ($changed ? 'Changed: '.implode(', ', array_map(fn ($key) => self::RECORDED[$key], $changed)).'.' : 'Saved with no change.').($reported ? ' '.self::REPORTED_NOTE : ''), $or->office_id);

            return $orNo;
        });
    }

    /**
     * Saves a receipt and its number in one transaction. The number was checked
     * first, but another save can still take it in between: the database refuses
     * the second, and the person is told so.
     *
     * @template T
     *
     * @param  \Closure(): T  $save
     * @return T
     */
    private function savingNumber(\Closure $save): mixed
    {
        try {
            return DB::transaction($save);
        } catch (UniqueConstraintViolationException $e) {
            throw str_contains($e->getMessage(), 'uq_or_no') ? new OrRefused('That OR number was just used on another receipt. Nothing was saved. Check the number and try again.') : $e;
        }
    }

    /**
     * An OR number a person chose, with the one it replaced. Written in the
     * receipt's own transaction, unlike the rest of issuing: a number changed by
     * hand is either on record or not used.
     */
    private function recordNumberChange(OrHeader $or, ?string $before, string $action, User $by): void
    {
        AuditEntry::record('or_number_manual', 'or_headers', $or->or_no, ['or_no' => $before], ['or_no' => $or->or_no, 'or_id' => $or->id, 'action' => $action], $by->username,
            'OR number changed by hand from '.($before ?? '(none available)')." to {$or->or_no}: {$action}.", $or->office_id);
    }

    /**
     * What both forms send, checked and tidied: names in capitals, the payment
     * details of the chosen mode, and the lines. A blank line is left out; one with
     * an amount but no code is refused, so the receipt cannot come out smaller
     * than the total on screen.
     *
     * @return array{payor:string,col_off:string,mode:int,details:array,items:list<array>,lines:list<array>,names:list<string>}
     */
    private function prepared(array $in): array
    {
        $mode = (int) $in['trans_type'];
        $details = $this->paymentDetails($mode, $in);

        $payor = mb_strtoupper(trim($in['payor']));
        $colOff = mb_strtoupper(trim($in['col_off']));
        if ($payor === '') {
            throw new OrRefused('Payor is required.');
        }
        if ($colOff === '') {
            throw new OrRefused('Collecting Officer is required.');
        }

        $items = [];
        $lines = [];
        foreach ($in['items'] as $i => $line) {
            $desc = (string) ($line['descript'] ?? '');
            if ($why = OrDescription::refusal($desc, $i + 1)) {
                throw new OrRefused($why);
            }
            $code = trim((string) ($line['code'] ?? ''));
            $amount = round((float) ($line['amount'] ?? 0), 2);
            if ($code === '') {
                if ($amount != 0.0) {
                    throw new OrRefused('Line '.($i + 1).' has an amount but no account code. Choose the account code or remove the line.');
                }

                continue;
            }
            $items[] = ['code' => $code, 'nature' => trim((string) ($line['nature'] ?? '')), 'descript' => OrDescription::normalize($desc), 'amount' => $amount, 'origin' => ($line['origin'] ?? 'user') === 'system' ? 'system' : 'user'];
            $lines[] = ['code' => $code, 'amount' => $amount, 'descript' => $desc, 'qty' => max(1, (int) ($line['qty'] ?? 1))];
        }
        if (! $items) {
            throw new OrRefused('At least one line item is required.');
        }

        $names = array_values(array_filter(array_map(fn ($n) => trim((string) $n), $in['payees'] ?? []), fn ($n) => $n !== ''));

        return compact('payor', 'mode', 'details', 'items', 'lines', 'names') + ['col_off' => $colOff];
    }

    /** @return list<string> */
    private function reportsOf(OrHeader $or): array
    {
        return ReportedReceipt::reports($or->office_id, $or->or_date->toDateString(), (string) $or->fund_no);
    }

    /**
     * @param  list<string>  $reported
     * @return array{already_reported?: list<string>}
     */
    private function reportedDetail(array $reported): array
    {
        return $reported ? ['already_reported' => $reported] : [];
    }

    /**
     * The receipt as it stands in the database, for the audit trail: an edit
     * replaces its lines and names and a delete removes them, so nothing else
     * keeps what they were.
     *
     * @return array<key-of<self::RECORDED>, mixed>
     */
    public function snapshot(OrHeader $or): array
    {
        $details = ['chk_bank', 'chk_no', 'chk_date', 'mo_no', 'mo_date', 'lddap_no', 'lddap_date', 'eft_source', 'eft_ref_no', 'eft_date'];

        return [
            'or_no' => $or->or_no,
            'or_date' => $or->or_date->toDateString(),
            'fund_no' => (string) $or->fund_no,
            'payor' => $or->payor,
            'col_off' => $or->col_off,
            'payment' => $or->trans_type->label(),
            'payment_details' => array_filter(array_map(fn ($v) => $v instanceof CarbonInterface ? $v->toDateString() : $v, $or->only($details)), fn ($v) => $v !== null),
            'total' => $or->total,
            'items' => $or->items()->orderBy('id')->get()->map(fn ($item) => $item->only(['code', 'nature', 'descript', 'amount']))->all(),
            'payees' => $or->payees()->orderBy('seq')->pluck('payee_name')->all(),
        ];
    }

    /** The lines and names of a receipt, copying its number, date and fund onto each line. */
    private function writeLines(OrHeader $or, array $items, array $names): void
    {
        $or->items()->createMany(array_map(fn ($it) => [
            'office_id' => $or->office_id, 'or_no' => $or->or_no, 'or_date' => $or->or_date->toDateString(), 'fund_no' => $or->fund_no, 'fund_desc' => $or->fund_desc,
            'code' => $it['code'], 'nature' => $it['nature'], 'descript' => $it['descript'] ?: null, 'amount' => $it['amount'], 'origin' => $it['origin'],
        ], $items));
        $or->payees()->createMany(array_map(fn ($name, $i) => ['seq' => $i + 1, 'payee_name' => $name], $names, array_keys($names)));
    }

    private function agency(): string
    {
        return DB::table('settings')->where('setting_key', 'agency_name')->value('setting_value') ?: 'CIVIL SERVICE COMMISSION';
    }

    /** Each payment mode keeps only its own detail fields; every other is cleared so a change of mode leaves nothing stale. */
    private function paymentDetails(int $mode, array $in): array
    {
        $fields = self::PAYMENT_DETAILS;
        $kinds = [2 => 'check', 3 => 'money order', 4 => 'LDDAP', 5 => 'EFT'];

        $out = array_fill_keys(array_merge(...array_map('array_keys', $fields)), null);
        foreach ($fields[$mode] ?? [] as $key => $label) {
            $out[$key] = trim((string) ($in[$key] ?? '')) ?: throw new OrRefused("{$label} is required for {$kinds[$mode]} payments.");
        }

        return $out;
    }

    /** The receipt, held until the transaction ends; an imported one is refused. */
    public function lock(OrHeader $or): OrHeader
    {
        $locked = OrHeader::query()->whereKey($or->id)->lockForUpdate()->first()
            ?? throw new OrRefused('OR not found.');

        // A receipt imported from the legacy system is history: it no longer
        // matches the record it came from if it changes (legacy_import_records).
        if (LegacyImportRecord::where('header_id', $locked->id)->exists()) {
            throw new OrRefused('This receipt was imported from the legacy OR system. Imported receipts are read-only: they cannot be edited, cancelled, deleted or printed in URRS. Nothing was changed.');
        }

        return $locked;
    }
}
