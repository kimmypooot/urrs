<?php

namespace Tests\Feature;

use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Deleting a receipt of a used-up range needs a bonded officer's approval, with remarks; every deleted receipt stays viewable. */
class OrDeletionApprovalTest extends TestCase
{
    use RefreshDatabase;

    private int $office;

    private User $ana;

    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('funds')->insert(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        $this->office = self::homeOffice();
        $this->ana = $this->bonded('ana', 11, $this->office);
        $this->ben = $this->bonded('ben', 12, $this->office);
        DB::table('or_number_ranges')->insert([
            ['range_start' => '0001', 'range_end' => '0001', 'current_no' => '0001', 'is_active' => 0, 'created_by' => 'T', 'office_id' => $this->office], // used up, though its flag does not say so
            ['range_start' => '0100', 'range_end' => '0199', 'current_no' => '0100', 'is_active' => 1, 'created_by' => 'T', 'office_id' => $this->office],
        ]);
    }

    private function bonded(string $username, int $imis, int $office, array $signatory = []): User
    {
        DB::table('signatories')->insert($signatory + ['signat_name' => strtoupper($username), 'designation' => 'Cashier', 'is_bonded' => 1, 'is_active' => 1, 'imis_user_id' => $imis, 'office_id' => $office]);

        return User::factory()->create(['username' => $username, 'imis_user_id' => $imis, 'office_id' => $office]);
    }

    private function receipt(string $no = '0001'): OrHeader
    {
        $or = OrHeader::forceCreate(['or_no' => $no, 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'DOE, JANE', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 150, 'trans_type' => 1, 'col_off' => 'ANA', 'created_by' => 'ana', 'office_id' => $this->office]);
        OrItem::create(['office_id' => $this->office, 'header_id' => $or->id, 'or_no' => $no, 'or_date' => '2026-01-02', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'code' => '100', 'nature' => 'EXAM FEE', 'amount' => 150]);

        return $or;
    }

    /** Ana asks to delete a receipt of the used-up range; gives back the request. */
    private function asked(OrHeader $or): object
    {
        $this->actingAs($this->ana)->delete("/or/{$or->id}", ['reason' => 'Wrong payor'])->assertSessionHas('status', fn ($m) => str_contains($m, 'approval'));

        return DB::table('or_deletion_requests')->sole();
    }

    public function test_a_receipt_of_a_used_up_range_is_not_deleted_but_sent_for_approval(): void
    {
        $or = $this->receipt();
        $this->actingAs($this->ana)->get("/or/{$or->id}")->assertInertia(fn ($p) => $p->where('deletion', ['approval' => true, 'pending' => false]));
        $request = $this->asked($or);

        $this->assertNotNull(OrHeader::find($or->id));
        $this->assertSame(['pending', 'ana', 'Wrong payor', '0001', $this->office], [$request->status, $request->requested_by, $request->reason, $request->or_no, $request->office_id]);
        $this->assertSame(0, DB::table('recycled_or_numbers')->count());
        $this->assertDatabaseHas('audit_log', ['event_type' => 'or_delete_request', 'record_key' => '0001', 'username' => 'ana']);

        $this->get("/or/{$or->id}")->assertInertia(fn ($p) => $p->where('deletion.pending', true)->where('actions.delete', false));
        $this->delete("/or/{$or->id}", ['reason' => 'again'])->assertSessionHas('error', fn ($m) => str_contains($m, 'already'));
        $this->assertSame(1, DB::table('or_deletion_requests')->count());
    }

    public function test_a_receipt_of_a_range_with_numbers_left_is_deleted_at_once(): void
    {
        $or = $this->receipt('0100');
        $this->actingAs($this->ana)->delete("/or/{$or->id}", ['reason' => 'Not issued'])->assertSessionHas('status');

        $this->assertNull(OrHeader::find($or->id));
        $this->assertSame(0, DB::table('or_deletion_requests')->count());
    }

    public function test_another_bonded_officer_approves_with_remarks_and_the_receipt_stays_viewable(): void
    {
        $id = $this->asked($or = $this->receipt())->id;

        $this->actingAs($this->ben)->post("/or/deleted/{$id}/approve", ['reason' => ' '])->assertSessionHasErrors('reason');
        $this->post("/or/deleted/{$id}/approve", ['reason' => 'Form is on file, unused'])->assertSessionHas('status');

        $this->assertNull(OrHeader::find($or->id));
        $this->assertDatabaseHas('recycled_or_numbers', ['or_no' => '0001', 'office_id' => $this->office]);
        $this->assertDatabaseHas('or_deletion_requests', ['id' => $id, 'status' => 'approved', 'decided_by' => 'ben', 'remarks' => 'Form is on file, unused']);

        $this->actingAs($this->ana)->get('/or/deleted')->assertInertia(fn ($p) => $p
            ->has('deleted.data', 1)
            ->where('deleted.data.0.or_no', '0001')->where('deleted.data.0.receipt.payor', 'DOE, JANE')
            ->where('deleted.data.0.receipt.items.0.nature', 'EXAM FEE')
            ->where('deleted.data.0.reason', 'Wrong payor')->where('deleted.data.0.remarks', 'Form is on file, unused')
            ->where('deleted.data.0.requested_by', 'ana')->where('deleted.data.0.approved_by', 'ben'));
        $this->post("/or/deleted/{$id}/approve", ['reason' => 'x'])->assertSessionHas('error');
    }

    public function test_a_bonded_officer_may_approve_their_own_request_and_that_is_on_record(): void
    {
        $id = $this->asked($or = $this->receipt())->id;
        $this->get('/or/deleted')->assertInertia(fn ($p) => $p->where('requests.0.refusal', null)->where('requests.0.own', true));

        $this->post("/or/deleted/{$id}/approve", ['reason' => 'Only cashier today'])->assertSessionHas('status');

        $this->assertDatabaseMissing('or_headers', ['id' => $or->id]);
        $entry = DB::table('audit_log')->where('event_type', 'or_delete')->sole();
        $why = json_decode($entry->new_value, true);
        $this->assertSame(['ana', 'ana', true, 'Only cashier today'], [$why['requested_by'], $why['approved_by'], $why['self_approved'], $why['remarks']]);
        $this->assertStringContainsString('Self-approved', $entry->notes);
        $this->get('/or/deleted')->assertInertia(fn ($p) => $p->where('deleted.data.0.self_approved', true));
    }

    public function test_a_request_approved_by_someone_else_is_not_marked_self_approved(): void
    {
        $id = $this->asked($this->receipt())->id;
        $this->actingAs($this->ben)->post("/or/deleted/{$id}/approve", ['reason' => 'ok']);

        $entry = DB::table('audit_log')->where('event_type', 'or_delete')->sole();
        $this->assertFalse(json_decode($entry->new_value, true)['self_approved']);
        $this->assertStringNotContainsString('Self-approved', (string) $entry->notes);
    }

    public function test_the_number_freed_by_an_approved_deletion_can_be_issued_after_its_range_is_activated(): void
    {
        $id = $this->asked($this->receipt())->id;
        $this->actingAs($this->ben)->post("/or/deleted/{$id}/approve", ['reason' => 'ok']);

        [$old, $active] = DB::table('or_number_ranges')->orderBy('id')->pluck('id')->all();
        $this->post("/maintenance/or-ranges/{$old}/activate", ['active_id' => $active, 'reason' => 'Reuse 0001'])->assertSessionHas('status', fn ($m) => str_contains($m, 'Next OR: 0001'));
    }

    public function test_a_rejected_request_leaves_the_receipt_and_can_be_made_again(): void
    {
        $id = $this->asked($or = $this->receipt())->id;

        $this->actingAs($this->ben)->post("/or/deleted/{$id}/reject", ['reason' => 'Cancel it instead'])->assertSessionHas('status');
        $this->assertNotNull(OrHeader::find($or->id));
        $this->assertDatabaseHas('or_deletion_requests', ['id' => $id, 'status' => 'rejected', 'remarks' => 'Cancel it instead']);
        $this->assertDatabaseHas('audit_log', ['event_type' => 'or_delete_reject', 'record_key' => '0001', 'username' => 'ben']);

        $this->actingAs($this->ana)->delete("/or/{$or->id}", ['reason' => 'Really wrong']);
        $this->assertSame(1, DB::table('or_deletion_requests')->where('status', 'pending')->count());
    }

    public function test_only_a_bonded_officer_of_the_office_may_decide(): void
    {
        $id = $this->asked($or = $this->receipt())->id;
        $samar = DB::table('offices')->insertGetId(['office_name' => 'Samar', 'imis_code' => 'SFO', 'office_address' => 'A', 'contact_details' => 'N/A']);

        $refused = [
            'not a signatory' => User::factory()->create(['office_id' => $this->office, 'imis_user_id' => 21]),
            'not bonded' => $this->bonded('cy', 22, $this->office, ['is_bonded' => 0]),
            'no longer active' => $this->bonded('di', 23, $this->office, ['is_active' => 0]),
            'an administrator who is not bonded' => User::factory()->administrator()->create(['office_id' => $this->office, 'imis_user_id' => 24]),
        ];
        $alternate = $this->bonded('ed', 25, $this->office);
        $alternate->forceFill(['role' => 'alternate-cashier'])->save();
        foreach ($refused + ['an alternate cashier' => $alternate] as $user) {
            foreach (['approve', 'reject'] as $act) {
                $this->actingAs($user)->post("/or/deleted/{$id}/{$act}", ['reason' => 'x'])->assertSessionHas('error');
                $this->assertDatabaseHas('or_deletion_requests', ['id' => $id, 'status' => 'pending']);
            }
        }
        $this->actingAs($this->bonded('flo', 26, $samar))->post("/or/deleted/{$id}/approve", ['reason' => 'x'])->assertNotFound();
        $this->get('/or/deleted')->assertInertia(fn ($p) => $p->where('requests', [])->where('deleted.data', []));
        $this->assertDatabaseHas('or_headers', ['id' => $or->id]);
    }

    public function test_a_receipt_changed_or_cancelled_after_the_request_is_not_deleted(): void
    {
        $id = $this->asked($or = $this->receipt())->id;
        $or->forceFill(['payor' => 'SOMEONE ELSE'])->save();
        $this->actingAs($this->ben)->post("/or/deleted/{$id}/approve", ['reason' => 'x'])->assertSessionHas('error', fn ($m) => str_contains($m, 'changed'));

        $or->forceFill(['payor' => 'DOE, JANE', 'is_cancelled' => 1])->save();
        $this->post("/or/deleted/{$id}/approve", ['reason' => 'x'])->assertSessionHas('error');
        $this->assertNotNull(OrHeader::find($or->id));
        $this->assertDatabaseHas('or_deletion_requests', ['id' => $id, 'status' => 'pending']);
    }

    public function test_the_dashboard_tells_whoever_can_decide(): void
    {
        $this->asked($this->receipt());
        $titles = fn (User $u) => array_column($this->actingAs($u)->get('/dashboard')->viewData('page')['props']['notices'] ?? [], 'title');

        $this->assertContains('1 OR deletion waiting for your approval', $titles($this->ben));
        $this->assertContains('1 OR deletion waiting for your approval', $titles($this->ana)); // may approve their own
        $this->assertNotContains('1 OR deletion waiting for your approval', $titles(User::factory()->create(['office_id' => $this->office, 'imis_user_id' => 21])));
    }

    public function test_deletions_recorded_before_the_whole_receipt_was_kept_are_listed_with_what_there_is(): void
    {
        DB::table('audit_log')->insert(['event_type' => 'or_delete', 'table_name' => 'or_headers', 'record_key' => '0055', 'old_value' => '{"or_no":"0055","payor":"X","total":"5.00"}', 'new_value' => '{"deleted_by":"T","reason":"old"}', 'username' => 'T', 'office_id' => null]);

        $this->actingAs($this->ana)->get('/or/deleted')->assertInertia(fn ($p) => $p->has('deleted.data', 0)); // no office on record
        $this->actingAs(User::factory()->administrator()->create(['office_id' => null]))->get('/or/deleted?search=0055')
            ->assertInertia(fn ($p) => $p->has('deleted.data', 1)->where('deleted.data.0.reason', 'old')->where('deleted.data.0.remarks', null));
    }
}
