<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\OrRefused;
use App\Models\AuditEntry;
use App\Models\OrHeader;
use App\Models\User;
use App\Support\OfficeScope;
use App\Support\OrNumberRange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a receipt frees its OR number, which puts a used-up range back in use. So a receipt of a
 * used-up range is deleted only when a bonded officer of its office approves
 * with remarks. They may approve what they asked for themselves; the audit trail then says so. The request keeps the receipt as it stood; the audit trail keeps every deleted one.
 */
final class OrDeletions
{
    public function __construct(private OrService $receipts) {}

    /** Not until the migration has run, nor after restoring a backup from before it. */
    public static function ready(): bool
    {
        return Schema::hasTable('or_deletion_requests');
    }

    /** Whether the receipt's number is in a range of its office with no number left. */
    public static function needsApproval(OrHeader $or): bool
    {
        return DB::table('or_number_ranges')->where('office_id', $or->office_id)->get()
            ->contains(fn ($r) => OrNumberRange::inRange($or->or_no, $r->range_start, $r->range_end) && OrRanges::remaining($r) === 0);
    }

    public static function pendingFor(OrHeader $or): bool
    {
        return self::ready() && DB::table('or_deletion_requests')->where('header_id', $or->id)->where('status', 'pending')->exists();
    }

    /** Why this person cannot decide on a request, or null when they can. */
    public static function refusal(User $user, object $request): ?string
    {
        $bonded = $user->imis_user_id !== null && $user->role !== UserRole::AlternateCashier
            && DB::table('signatories')->where('office_id', $request->office_id)->where('imis_user_id', $user->imis_user_id)->where('is_active', 1)->where('is_bonded', 1)->exists();

        return $bonded ? null : 'Only a bonded officer of the office that issued the receipt can decide.';
    }

    /** How many requests wait for this person's decision. */
    public static function waitingFor(User $user): int
    {
        return self::ready()
            ? OfficeScope::table('or_deletion_requests')->where('status', 'pending')->get(['office_id'])->filter(fn ($r) => self::refusal($user, $r) === null)->count()
            : 0;
    }

    public function ask(OrHeader $or, string $reason, string $by): void
    {
        self::ready() || throw new OrRefused('This receipt belongs to a used-up OR number range, so deleting it needs approval, which is not set up yet. Ask an administrator to update the URRS database. Nothing was changed.');

        DB::transaction(function () use ($or, $reason, $by) {
            $or = $this->receipts->lock($or); // two requests for one receipt wait for each other here
            if ($or->is_cancelled) {
                throw new OrRefused('A cancelled OR cannot be deleted.');
            }
            if (self::pendingFor($or)) {
                throw new OrRefused("Deleting OR {$or->or_no} is already waiting for approval.");
            }
            DB::table('or_deletion_requests')->insert([
                'office_id' => $or->office_id, 'header_id' => $or->id, 'or_no' => $or->or_no, 'receipt' => $this->recorded($or),
                'reason' => $reason, 'requested_by' => $by, 'requested_at' => now(),
            ]);
            AuditEntry::record('or_delete_request', 'or_headers', $or->or_no, null, ['reason' => $reason], $by, null, $or->office_id);
        });
    }

    /** Approves (the receipt is deleted) or rejects (it stays). Returns the OR number. */
    public function decide(int $id, bool $approve, string $remarks, User $by): string
    {
        return DB::transaction(function () use ($id, $approve, $remarks, $by) {
            $r = OfficeScope::table('or_deletion_requests')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($r->status !== 'pending') {
                throw new OrRefused("This request was already {$r->status} by {$r->decided_by}. Nothing was changed.");
            }
            if ($why = self::refusal($by, $r)) {
                throw new OrRefused($why.' Nothing was changed.');
            }

            if ($approve) {
                $or = OrHeader::ofOffice($r->office_id)->find($r->header_id) ?? throw new OrRefused("OR {$r->or_no} no longer exists. Reject the request to close it.");
                $or = $this->receipts->lock($or);
                if ($this->recorded($or) !== $r->receipt) {
                    throw new OrRefused("OR {$r->or_no} was changed after this deletion was asked for. Reject the request; it can be asked for again. Nothing was changed.");
                }
                $this->receipts->delete($or, $r->reason, $by->username, ['requested_by' => $r->requested_by, 'approved_by' => $by->username, 'self_approved' => $r->requested_by === $by->username, 'remarks' => $remarks]);
            } else {
                AuditEntry::record('or_delete_reject', 'or_headers', $r->or_no, null, ['requested_by' => $r->requested_by, 'reason' => $r->reason, 'remarks' => $remarks], $by->username, null, $r->office_id);
            }
            DB::table('or_deletion_requests')->where('id', $id)->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->username, 'decided_at' => now(), 'remarks' => $remarks]);

            return $r->or_no;
        });
    }

    private function recorded(OrHeader $or): string
    {
        return json_encode($this->receipts->snapshot($or), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
