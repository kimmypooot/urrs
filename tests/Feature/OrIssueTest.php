<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\OrNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrIssueTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'TRUST', 'fund_acct' => 'B']);
        foreach ([['02', '628-06-01', 'LEGAL RESEARCH FEE'], ['02', '680', 'PHOTO CAPTURE'], ['02', '500', 'EXAM FEE'], ['01', '100', 'GENERAL FEE']] as [$f, $c, $n]) {
            DB::table('account_codes')->insert(['fund_no' => $f, 'code' => $c, 'nature' => $n]);
        }
        foreach ([
            ['fund_no' => '02', 'code' => '628-06-01', 'shrt_desc' => 'LRF', 'amount' => 50],
            ['fund_no' => '02', 'code' => '680', 'shrt_desc' => 'PHOTO', 'amount' => 30],
            ['fund_no' => '02', 'code' => '500', 'shrt_desc' => 'EXAM FEE', 'amount' => 500, 'with_legal_research' => 1, 'allow_multiple_copies' => 0],
        ] as $row) {
            DB::table('preset_fees')->insert($row);
        }

        $this->user = User::factory()->create(['username' => 'a-user-name-longer-than-twenty']);
    }

    private function range(string $start = '0001', string $end = '0010', ?string $current = null, array $over = []): int
    {
        return DB::table('or_number_ranges')->insertGetId($over + ['office_id' => self::homeOffice(), 'range_start' => $start, 'range_end' => $end, 'current_no' => $current ?? $start, 'is_active' => 1, 'created_by' => 'T']);
    }

    private function recycle(string $orNo, string $at = '2026-01-01 00:00:00'): void
    {
        DB::table('recycled_or_numbers')->insert(['office_id' => self::homeOffice(), 'or_no' => $orNo, 'recycled_at' => $at, 'recycled_by' => 'T']);
    }

    private function form(array $over = []): array
    {
        return $over + [
            'or_no' => '', 'or_date' => now()->toDateString(), 'fund_no' => '01', 'payor' => 'doe, jane', 'col_off' => 'rey uy', 'trans_type' => 1,
            'items' => [['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => 'GENERAL FEE', 'amount' => 150, 'origin' => 'user', 'qty' => 1]],
            'payees' => [],
        ];
    }

    private function issue(array $over = [])
    {
        return $this->actingAs($this->user)->post('/or', $this->form($over));
    }

    public function test_issuing_takes_the_next_number_and_saves_everything_together(): void
    {
        $this->range();

        $response = $this->issue(['payees' => ['Ann', ' ', 'Bob']]);

        $or = OrHeader::sole();
        $response->assertRedirect("/or/{$or->id}")->assertSessionHas('status', 'Official Receipt issued successfully.');
        $this->assertSame('0001', $or->or_no);
        $this->assertSame(['DOE, JANE', 'REY UY', '150.00', $this->user->username], [$or->payor, $or->col_off, $or->total, $or->created_by]);
        $this->assertSame('GENERAL', $or->fund_desc);
        $this->assertSame(now()->toDateString(), $or->or_date_original->toDateString());
        $this->assertFalse($or->or_date_modified);
        $this->assertSame(['0001'], $or->items()->pluck('or_no')->all());
        $this->assertSame(['Ann', 'Bob'], $or->payees()->orderBy('seq')->pluck('payee_name')->all());
        $this->assertSame('0002', DB::table('or_number_ranges')->value('current_no'));
        $audit = DB::table('audit_log')->where('event_type', 'or_create')->first();
        $this->assertSame(['0001', null, 2], [$audit->record_key, $audit->old_value, json_decode($audit->new_value)->payees]);
    }

    public function test_numbers_follow_one_another_and_a_date_other_than_today_is_flagged(): void
    {
        $this->range();

        $this->issue();
        $this->issue(['or_date' => '2026-01-05']);

        $this->assertSame(['0001', '0002'], OrHeader::orderBy('id')->pluck('or_no')->all());
        $this->assertTrue(OrHeader::where('or_no', '0002')->value('or_date_modified') == 1);
    }

    public function test_a_receipt_cannot_be_issued_with_a_future_date(): void
    {
        $this->range();

        $this->issue(['or_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('or_date');
        $this->assertDatabaseCount('or_headers', 0);
    }

    public function test_a_recycled_number_in_the_active_range_comes_first_oldest_first_and_others_stay(): void
    {
        $this->range('0100', '0200', '0105');
        $this->recycle('0103', '2026-02-01 00:00:00');
        $this->recycle('0102', '2026-01-01 00:00:00'); // older: first
        $this->recycle('0007', '2025-01-01 00:00:00'); // another booklet: untouched

        $this->assertSame(['or_no' => '0102', 'source' => 'recycled'], OrNumbers::peek());
        $this->issue();
        $this->issue();
        $this->issue();

        $this->assertSame(['0102', '0103', '0105'], OrHeader::orderBy('id')->pluck('or_no')->all());
        $this->assertSame(['0007'], DB::table('recycled_or_numbers')->pluck('or_no')->all());
    }

    public function test_a_stale_recycled_number_already_on_a_receipt_is_dropped_not_reused(): void
    {
        $this->range();
        $this->recycle('0001');
        $this->recycle('0002');
        OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => '0001', 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'G', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);

        $this->issue();

        $this->assertSame('0002', OrHeader::orderByDesc('id')->value('or_no'));
        $this->assertSame(0, DB::table('recycled_or_numbers')->count());
    }

    public function test_the_counter_skips_numbers_already_on_receipts(): void
    {
        $this->range('0001', '0010', '0003');
        foreach (['0003', '0004'] as $n) {
            OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => $n, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'G', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        }

        $this->issue();

        $this->assertSame('0005', OrHeader::orderByDesc('id')->value('or_no'));
        $this->assertSame('0006', DB::table('or_number_ranges')->value('current_no'));
    }

    public function test_the_last_number_uses_the_range_up_and_the_next_issue_is_refused(): void
    {
        $this->range('0001', '0002', '0002');

        $this->issue()->assertSessionHas('status');
        $this->assertSame(1, (int) DB::table('or_number_ranges')->value('is_exhausted'));
        $this->assertNull(OrNumbers::peek());

        $this->issue()->assertSessionHas('error', fn ($m) => str_contains($m, 'No OR number is available'));
        $this->assertSame(1, OrHeader::count());
    }

    public function test_with_no_active_range_nothing_is_saved(): void
    {
        $this->range(over: ['is_active' => 0]);

        $this->issue()->assertSessionHas('error', fn ($m) => str_contains($m, 'No OR number is available'));
        $this->assertSame(0, OrHeader::count());
        $this->assertSame('0001', DB::table('or_number_ranges')->value('current_no'));
    }

    public function test_a_number_typed_by_hand_is_used_without_touching_the_range_and_must_be_new(): void
    {
        $this->range();
        $this->recycle('0005');

        $this->issue(['or_no' => '0009'])->assertSessionHas('status');
        $this->assertSame('0009', OrHeader::sole()->or_no);
        $this->assertSame('0001', DB::table('or_number_ranges')->value('current_no'));
        $this->assertSame(1, DB::table('recycled_or_numbers')->count());

        $this->issue(['or_no' => '0009'])->assertSessionHas('error', 'OR number 0009 already exists in the system. Use a different number.');
        $this->assertSame(1, OrHeader::count());
    }

    public function test_a_refused_receipt_does_not_use_up_a_number(): void
    {
        $this->range();
        $this->recycle('0004');

        $this->issue(['items' => [['code' => '', 'amount' => 20]]])->assertSessionHas('error', 'Line 1 has an amount but no account code. Choose the account code or remove the line.');
        $this->issue(['payor' => ' '])->assertSessionHasErrors('payor');
        $this->issue(['items' => [['code' => '500', 'nature' => 'N', 'descript' => 'EXAM FEE', 'amount' => 500, 'qty' => 2]], 'fund_no' => '02'])->assertSessionHas('error');

        $this->assertSame(0, OrHeader::count());
        $this->assertSame('0001', DB::table('or_number_ranges')->value('current_no'));
        $this->assertSame(['0004'], DB::table('recycled_or_numbers')->pluck('or_no')->all());
    }

    public function test_blank_lines_are_left_out_and_a_fund_must_exist(): void
    {
        $this->range();

        $this->issue(['items' => [['code' => '', 'amount' => ''], ['code' => '100', 'nature' => 'N', 'descript' => '', 'amount' => '12.5', 'qty' => 1]]]);
        $this->assertSame(1, OrHeader::sole()->items()->count());

        $this->issue(['fund_no' => '99'])->assertSessionHas('error', 'Invalid fund selected.');
        $this->issue(['items' => [['code' => '', 'amount' => 0]]])->assertSessionHas('error', 'At least one line item is required.');
    }

    public function test_the_fund_must_be_active_for_the_users_office(): void
    {
        $this->range();
        $office = DB::table('offices')->insertGetId(['office_name' => 'Field', 'office_address' => 'a', 'contact_details' => 'c', 'funds_configured' => 1]);
        DB::table('office_funds')->insert(['office_id' => $office, 'fund_no' => '02', 'is_default' => 1]);
        $this->user->forceFill(['office_id' => $office])->save();

        $this->issue(['fund_no' => '01'])->assertSessionHas('error', fn ($m) => str_contains($m, 'Fund 01 is not active for new Official Receipts in Field'));
        $this->assertSame(0, OrHeader::count());

        DB::table('office_funds')->where('office_id', $office)->delete();
        $this->issue(['fund_no' => '02', 'items' => [['code' => '500', 'nature' => 'N', 'descript' => '', 'amount' => 500, 'qty' => 1]]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'No funds are active'));
    }

    public function test_additional_fees_are_added_priced_from_the_preset_and_stale_ones_withdrawn(): void
    {
        $this->range();

        $this->issue(['fund_no' => '02', 'items' => [['code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'EXAM FEE', 'amount' => 500, 'qty' => 1]]]);
        $or = OrHeader::sole();
        $this->assertSame(['500', '628-06-01'], $or->items()->orderBy('id')->pluck('code')->all());
        $this->assertSame('550.00', $or->total);

        // An automatic line nothing implies is withdrawn; one that is implied is re-priced from the preset.
        $this->issue(['fund_no' => '02', 'items' => [
            ['code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'EXAM FEE', 'amount' => 500, 'qty' => 1],
            ['code' => '628-06-01', 'nature' => 'LRF', 'descript' => 'LRF', 'amount' => 1, 'origin' => 'system'],
            ['code' => '680', 'nature' => 'PHOTO', 'descript' => 'PHOTO', 'amount' => 30, 'origin' => 'system'],
        ]]);
        $second = OrHeader::orderByDesc('id')->first();
        $this->assertSame([['500', '500.00'], ['628-06-01', '50.00']], $second->items()->orderBy('id')->get()->map(fn ($i) => [$i->code, $i->amount])->all());
    }

    public function test_a_fee_fills_its_default_description_and_a_receipt_never_changes_the_fee(): void
    {
        $this->range();
        DB::table('account_codes')->insert(['fund_no' => '02', 'code' => '900', 'nature' => 'NO FEE']);
        DB::table('preset_fees')->where('code', '500')->update(['or_description' => 'Examination fee, March 2026']);
        DB::table('preset_fees')->where('code', '628-06-01')->update(['or_description' => 'Legal research']);

        $codes = collect($this->actingAs($this->user)->getJson('/or/codes?fund_no=02')->assertOk()->json())->pluck('descript', 'code');
        $this->assertSame(['Examination fee, March 2026', 'PHOTO', ''], [$codes['500'], $codes['680'], $codes['900']]);

        $this->issue(['fund_no' => '02', 'items' => [['code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'Typed for this one', 'amount' => 500, 'qty' => 1]]]);
        $or = OrHeader::sole();
        $this->assertSame(['Typed for this one', 'Legal research'], $or->items()->orderBy('id')->pluck('descript')->all());
        $this->assertSame('Examination fee, March 2026', DB::table('preset_fees')->where('code', '500')->value('or_description'));

        DB::table('preset_fees')->update(['or_description' => 'Changed later']);
        $this->assertSame(['Typed for this one', 'Legal research'], $or->items()->orderBy('id')->pluck('descript')->all());
    }

    public function test_the_form_offers_the_next_number_the_funds_and_the_default(): void
    {
        $this->range('0100', '0200', '0150');
        $this->recycle('0120');
        DB::table('settings')->insert(['setting_key' => 'signatory_approved_by@'.self::homeOffice(), 'setting_value' => 'Rey Uy']);

        $props = $this->actingAs($this->user)->get('/or/create')->assertOk()->viewData('page')['props']['issue'];

        $this->assertSame(['or_no' => '0120', 'source' => 'recycled'], $props['next']);
        $this->assertSame(['01', '02'], array_column($props['funds'], 'fund_no'));
        $this->assertSame('REY UY', $props['colOff']);
        $this->assertNull($props['blocked']);
        $this->assertSame(now()->toDateString(), $props['today']);
    }

    public function test_the_form_says_so_when_the_office_has_no_funds_or_there_is_no_range(): void
    {
        $this->assertNull($this->actingAs($this->user)->get('/or/create')->viewData('page')['props']['issue']['next']);

        $office = DB::table('offices')->insertGetId(['office_name' => 'Field', 'office_address' => 'a', 'contact_details' => 'c', 'funds_configured' => 1]);
        $this->user->forceFill(['office_id' => $office])->save();
        $props = $this->get('/or/create')->viewData('page')['props']['issue'];
        $this->assertStringContainsString('No funds are active', $props['blocked']);
        $this->assertSame([], $props['funds']);
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/or/create')->assertRedirect('/login');
        $this->post('/or', $this->form())->assertRedirect('/login');
    }

    private function manualEntries()
    {
        return DB::table('audit_log')->where('event_type', 'or_number_manual')->get();
    }

    public function test_a_number_typed_by_hand_is_recorded_with_the_one_it_replaced(): void
    {
        $this->range();

        $this->issue(['or_no' => '0009', 'or_no_manual' => true])->assertSessionHas('status');

        $entry = $this->manualEntries()->sole();
        $or = OrHeader::sole();
        $this->assertSame(['0009', $this->user->username, 'or_headers'], [$entry->record_key, $entry->username, $entry->table_name]);
        $this->assertSame(['or_no' => '0001'], json_decode($entry->old_value, true));
        $this->assertSame(['or_no' => '0009', 'or_id' => $or->id, 'action' => 'issued with a number typed by hand'], json_decode($entry->new_value, true));
        $this->assertStringContainsString('from 0001 to 0009', $entry->notes);
        $this->assertSame(1, DB::table('audit_log')->where('event_type', 'or_create')->count());
    }

    public function test_automatic_numbers_and_the_next_number_typed_as_it_is_are_not_manual_changes(): void
    {
        $this->range();

        $this->issue()->assertSessionHas('status');
        $this->issue(['or_no' => '0002', 'or_no_manual' => true])->assertSessionHas('status');

        $this->assertSame(['0001', '0002'], OrHeader::orderBy('id')->pluck('or_no')->all());
        $this->assertSame('0003', DB::table('or_number_ranges')->value('current_no'));
        $this->assertCount(0, $this->manualEntries());
    }

    public function test_numbers_the_range_does_not_allow_are_refused_and_nothing_is_saved(): void
    {
        $this->range();

        foreach (['ABC' => 'digits only', '00-9' => 'digits only', '0011' => 'outside the active range (0001–0010)', '0000' => 'outside the active range', '9' => 'Use 0009', '00009' => 'Use 0009'] as $typed => $why) {
            $this->issue(['or_no' => (string) $typed, 'or_no_manual' => true])->assertSessionHas('error', fn ($m) => str_contains($m, $why));
        }
        $this->issue(['or_no' => '', 'or_no_manual' => true])->assertSessionHasErrors(['or_no' => 'Type the OR number, or choose Use Automatic Number.']);
        $this->issue(['or_no' => '00000000009', 'or_no_manual' => true])->assertSessionHasErrors('or_no');

        DB::table('or_number_ranges')->update(['is_active' => 0]);
        $this->issue(['or_no' => '0009', 'or_no_manual' => true])->assertSessionHas('error', fn ($m) => str_contains($m, 'no active OR number range'));

        $this->assertSame(0, OrHeader::count());
        $this->assertCount(0, $this->manualEntries());
    }

    public function test_a_typed_recycled_number_leaves_the_pool_and_skipped_numbers_are_still_issued(): void
    {
        $this->range('0001', '0010', '0003');
        $this->recycle('0001', '2026-01-01 00:00:00');
        $this->recycle('0002', '2026-01-02 00:00:00');

        $this->issue(['or_no' => '0002', 'or_no_manual' => true])->assertSessionHas('status');
        $this->assertSame(['0001'], DB::table('recycled_or_numbers')->pluck('or_no')->all());
        $this->issue(['or_no' => '0004', 'or_no_manual' => true])->assertSessionHas('status');

        foreach (range(1, 3) as $_) {
            $this->issue()->assertSessionHas('status');
        }
        $this->assertSame(['0002', '0004', '0001', '0003', '0005'], OrHeader::orderBy('id')->pluck('or_no')->all());
    }

    public function test_a_receipt_with_a_typed_number_is_not_saved_when_the_change_cannot_be_recorded(): void
    {
        $this->range();
        $this->recycle('0005');
        AuditEntry::creating(fn ($entry) => $entry->event_type === 'or_number_manual' ? throw new \RuntimeException('audit down') : null);

        $this->issue(['or_no' => '0005', 'or_no_manual' => true])->assertSessionHas('status'); // the next number: nothing to record
        $this->issue(['or_no' => '0009', 'or_no_manual' => true])->assertServerError();

        $this->assertSame(['0005'], OrHeader::pluck('or_no')->all());
        $this->assertCount(0, $this->manualEntries());
    }
}
