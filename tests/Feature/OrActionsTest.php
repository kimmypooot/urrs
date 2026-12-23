<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\OrPayee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '03', 'fund_desc' => 'TRAINING', 'fund_acct' => 'B']);
        $this->user = User::factory()->create(['username' => str_repeat('u', 40)]); // longer than the old 20
    }

    private function receipt(string $orNo = '0001'): OrHeader
    {
        $or = OrHeader::forceCreate([
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'DOE, JANE',
            'fund_no' => '03', 'fund_desc' => 'TRAINING', 'total' => 1500, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        OrItem::forceCreate(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => '2026-07-01', 'fund_no' => '03', 'fund_desc' => 'T', 'code' => 'c', 'nature' => 'n', 'amount' => 1500]);
        OrPayee::forceCreate(['header_id' => $or->id, 'seq' => 1, 'payee_name' => 'A']);

        return $or;
    }

    private function markImported(OrHeader $or): void
    {
        $batch = DB::table('legacy_import_batches')->insertGetId(['batch_code' => 'LI-1', 'source_name' => 'x', 'source_sha256' => str_repeat('a', 64), 'source_size' => 1, 'created_by' => 'T']);
        DB::table('legacy_import_records')->insert(['header_id' => $or->id, 'or_no' => $or->or_no, 'fingerprint' => str_repeat('b', 64), 'batch_id' => $batch]);
    }

    public function test_cancelling_marks_the_receipt_and_its_lines_and_is_audited(): void
    {
        $or = $this->receipt();

        $this->actingAs($this->user)->post("/or/{$or->id}/cancel", ['reason' => 'Spoiled form'])
            ->assertRedirect()->assertSessionHas('status', 'OR cancelled successfully.');

        $or->refresh();
        $this->assertTrue($or->is_cancelled);
        $this->assertSame($this->user->username, $or->cancelled_by);
        $this->assertSame('Spoiled form', $or->cancel_reason);
        $this->assertSame(1, $or->items()->where('is_cancelled', 1)->count());
        $audit = DB::table('audit_log')->where('event_type', 'or_cancel')->first();
        $this->assertSame('0001', $audit->record_key);
        $this->assertSame($this->user->username, $audit->username);
    }

    public function test_a_reason_is_required_and_a_receipt_cannot_be_cancelled_twice(): void
    {
        $or = $this->receipt();

        $this->actingAs($this->user)->post("/or/{$or->id}/cancel", ['reason' => ' '])->assertSessionHasErrors('reason');
        $this->assertFalse($or->refresh()->is_cancelled);

        $this->post("/or/{$or->id}/cancel", ['reason' => 'x']);
        $this->post("/or/{$or->id}/cancel", ['reason' => 'again'])->assertSessionHas('error', 'This OR is already cancelled.');
        $this->assertSame(1, DB::table('audit_log')->where('event_type', 'or_cancel')->count());
    }

    public function test_deleting_removes_the_receipt_and_recycles_its_number_into_the_active_range(): void
    {
        $or = $this->receipt();
        $rangeId = DB::table('or_number_ranges')->insertGetId(['office_id' => self::homeOffice(), 'range_start' => '0001', 'range_end' => '0100', 'current_no' => '0001', 'is_active' => 1, 'created_by' => 'T', 'source' => 'beginning']);
        DB::table('or_print_requests')->insert(['request_uid' => md5('a'), 'or_header_id' => $or->id, 'or_no' => '0001', 'action' => 'print', 'output' => 'pdf', 'requested_by' => 'T']);
        [$lines, $names] = [$or->items()->orderBy('id')->pluck('amount')->all(), $or->payees()->orderBy('seq')->pluck('payee_name')->all()];
        $this->assertNotEmpty($lines);
        $this->assertNotEmpty($names);

        $this->actingAs($this->user)->delete("/or/{$or->id}", ['reason' => 'Not issued'])
            ->assertRedirect('/or')->assertSessionHas('status');

        $this->assertNull(OrHeader::find($or->id));
        $this->assertSame(0, OrItem::where('header_id', $or->id)->count());
        $this->assertSame(0, OrPayee::where('header_id', $or->id)->count());
        $recycled = DB::table('recycled_or_numbers')->where('or_no', '0001')->first();
        $this->assertSame($rangeId, $recycled->range_id);
        $this->assertSame($this->user->username, $recycled->recycled_by);
        $this->assertNull(DB::table('or_print_requests')->where('request_uid', md5('a'))->value('or_header_id'));
        $this->assertSame('0001', DB::table('audit_log')->where('event_type', 'or_delete')->value('record_key'));

        // The receipt itself is gone, so the entry is the only place its lines and names remain.
        $kept = json_decode(DB::table('audit_log')->where('event_type', 'or_delete')->value('old_value'), true);
        $this->assertSame([$or->payor, $or->or_date->toDateString(), $or->total], [$kept['payor'], $kept['or_date'], $kept['total']]);
        $this->assertSame([$lines, $names], [array_column($kept['items'], 'amount'), $kept['payees']]);
    }

    public function test_deleting_the_same_number_twice_keeps_one_recycled_row(): void
    {
        foreach ([1, 2] as $round) {
            $or = $this->receipt();
            $this->actingAs($this->user)->delete("/or/{$or->id}", ['reason' => "round {$round}"]);
        }

        $this->assertSame(1, DB::table('recycled_or_numbers')->where('or_no', '0001')->count());
    }

    public function test_a_cancelled_receipt_cannot_be_deleted(): void
    {
        $or = $this->receipt();
        $this->actingAs($this->user)->post("/or/{$or->id}/cancel", ['reason' => 'x']);

        $this->delete("/or/{$or->id}", ['reason' => 'y'])->assertSessionHas('error', 'A cancelled OR cannot be deleted.');
        $this->assertNotNull(OrHeader::find($or->id));
    }

    public function test_an_imported_receipt_is_read_only(): void
    {
        $or = $this->receipt();
        $this->markImported($or);

        $this->actingAs($this->user)->post("/or/{$or->id}/cancel", ['reason' => 'x'])->assertSessionHas('error');
        $this->delete("/or/{$or->id}", ['reason' => 'x'])->assertSessionHas('error');

        $this->assertFalse($or->refresh()->is_cancelled);
        $this->assertNotNull(OrHeader::find($or->id));
        $this->assertSame(0, DB::table('audit_log')->count());
    }

    public function test_the_page_offers_only_the_actions_that_apply(): void
    {
        $open = $this->receipt('0001');
        $cancelled = $this->receipt('0002');
        $imported = $this->receipt('0003');
        $this->actingAs($this->user)->post("/or/{$cancelled->id}/cancel", ['reason' => 'x']);
        $this->markImported($imported);

        $actions = fn (OrHeader $or) => $this->get("/or/{$or->id}")->viewData('page')['props']['actions'];

        $this->assertSame(['print' => true, 'edit' => true, 'cancel' => true, 'delete' => true], $actions($open));
        $this->assertSame(['print' => true, 'edit' => false, 'cancel' => false, 'delete' => false], $actions($cancelled)); // a cancelled receipt still prints, marked CANCELLED
        $this->assertSame(['print' => false, 'edit' => false, 'cancel' => false, 'delete' => false], $actions($imported));
    }

    public function test_a_message_carries_an_id_so_the_kit_shows_it_once(): void
    {
        $or = $this->receipt();

        $page = $this->actingAs($this->user)->from("/or/{$or->id}")->followingRedirects()->post("/or/{$or->id}/cancel", ['reason' => 'x'])->viewData('page');

        $this->assertSame('OR cancelled successfully.', $page['props']['flash']['status']);
        $this->assertNotEmpty($page['props']['flash']['id']);
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->post('/or/1/cancel', ['reason' => 'x'])->assertRedirect('/login');
        $this->delete('/or/1', ['reason' => 'x'])->assertRedirect('/login');
    }
}
