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

class OrEditTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'TRUST', 'fund_acct' => 'B']);
        foreach ([['02', '628-06-01', 'LEGAL RESEARCH FEE'], ['02', '680', 'PHOTO CAPTURE'], ['02', '613-01', 'CERTIFICATION'], ['02', '500', 'EXAM FEE'], ['01', '100', 'GENERAL FEE']] as [$f, $c, $n]) {
            DB::table('account_codes')->insert(['fund_no' => $f, 'code' => $c, 'nature' => $n]);
        }
        $this->preset('02', '628-06-01', 'LRF', 50);
        $this->preset('02', '680', 'PHOTO', 30);
        $this->preset('02', '613-01', 'CERTIFICATION', 100);
        $this->preset('02', '500', 'EXAM FEE', 500, ['with_legal_research' => 1, 'with_photo_capture' => 1, 'allow_multiple_copies' => 0]);

        $this->user = User::factory()->create();
    }

    private function preset(string $fund, string $code, string $short, float $amount, array $extra = []): void
    {
        DB::table('preset_fees')->insert(['fund_no' => $fund, 'code' => $code, 'shrt_desc' => $short, 'amount' => $amount] + $extra);
    }

    private function receipt(string $orNo = '0001', string $fund = '02'): OrHeader
    {
        $or = OrHeader::forceCreate([
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'DOE, JANE',
            'fund_no' => $fund, 'fund_desc' => 'TRUST', 'total' => 100, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => '2026-07-01', 'fund_no' => $fund, 'fund_desc' => 'T', 'code' => '613-01', 'nature' => 'CERTIFICATION', 'descript' => 'CERTIFICATION (1 copy)', 'amount' => 100]);
        OrPayee::create(['header_id' => $or->id, 'seq' => 1, 'payee_name' => 'A']);

        return $or;
    }

    /** The form as the page would send it, with overrides. */
    private function form(OrHeader $or, array $over = []): array
    {
        return $over + [
            'or_no' => $or->or_no, 'or_date' => '2026-07-01', 'fund_no' => $or->fund_no, 'payor' => 'doe, jane', 'col_off' => 'x', 'trans_type' => 1,
            'items' => [['code' => '613-01', 'nature' => 'CERTIFICATION', 'descript' => 'CERTIFICATION (1 copy)', 'amount' => 100, 'origin' => 'user', 'qty' => 1]],
            'payees' => [],
        ];
    }

    private function save(OrHeader $or, array $over = [])
    {
        return $this->actingAs($this->user)->put("/or/{$or->id}", $this->form($or, $over));
    }

    public function test_saving_replaces_header_lines_and_names_and_recomputes_the_total(): void
    {
        $or = $this->receipt();

        $this->save($or, [
            'or_date' => '2026-07-05', 'payor' => ' roe, rick ',
            'items' => [
                ['code' => '613-01', 'nature' => 'CERTIFICATION', 'descript' => "  CERTIFICATION  \n\n (2 copies) ", 'amount' => 200, 'qty' => 2],
                ['code' => '', 'nature' => '', 'descript' => '', 'amount' => '', 'qty' => 1], // a blank line is left out
                ['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => '', 'amount' => '12.50', 'qty' => 1],
            ],
            'payees' => ['Ann', ' ', 'Bob'],
        ])->assertRedirect("/or/{$or->id}")->assertSessionHas('status', 'OR #0001 updated successfully.');

        $or->refresh();
        $this->assertSame('ROE, RICK', $or->payor);
        $this->assertSame('X', $or->col_off);
        $this->assertTrue($or->or_date_modified, 'A date other than the issued one is flagged.');
        $this->assertSame('212.50', $or->total);
        $this->assertSame(['CERTIFICATION'."\n".'(2 copies)', null], $or->items()->orderBy('id')->pluck('descript')->all());
        $this->assertSame(['Ann', 'Bob'], $or->payees()->orderBy('seq')->pluck('payee_name')->all());
        $this->assertSame([1, 2], $or->payees()->orderBy('seq')->pluck('seq')->all());
        $this->assertSame(['2026-07-05'], $or->items()->pluck('or_date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all());
        $this->assertSame('or_edit', DB::table('audit_log')->value('event_type'));
    }

    public function test_an_edit_records_the_whole_receipt_before_and_after_and_names_what_changed(): void
    {
        $this->range('0001', '0099');
        $or = $this->receipt();

        $this->save($or, [
            'or_no' => '0009', 'or_date' => '2026-07-05', 'payor' => 'roe, rick', 'trans_type' => 2, 'chk_bank' => 'LBP', 'chk_no' => '123', 'chk_date' => '2026-07-04',
            'items' => [['code' => '613-01', 'nature' => 'CERTIFICATION', 'descript' => 'CERTIFICATION (2 copies)', 'amount' => 200, 'qty' => 2]],
            'payees' => ['Peña', 'Bob'],
        ])->assertSessionHas('status');

        $entry = DB::table('audit_log')->where('event_type', 'or_edit')->sole();
        $this->assertEquals([
            'or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '02', 'payor' => 'DOE, JANE', 'col_off' => 'X', 'payment' => 'Cash', 'payment_details' => [], 'total' => '100.00',
            'items' => [['code' => '613-01', 'nature' => 'CERTIFICATION', 'descript' => 'CERTIFICATION (1 copy)', 'amount' => '100.00']], 'payees' => ['A'],
        ], json_decode($entry->old_value, true));
        $this->assertEquals([
            'or_no' => '0009', 'or_date' => '2026-07-05', 'fund_no' => '02', 'payor' => 'ROE, RICK', 'col_off' => 'X', 'payment' => 'Check',
            'payment_details' => ['chk_bank' => 'LBP', 'chk_no' => '123', 'chk_date' => '2026-07-04'], 'total' => '200.00',
            'items' => [['code' => '613-01', 'nature' => 'CERTIFICATION', 'descript' => 'CERTIFICATION (2 copies)', 'amount' => '200.00']], 'payees' => ['Peña', 'Bob'],
            'updated_by' => $this->user->username,
        ], json_decode($entry->new_value, true));
        $this->assertSame('Changed: OR number, date, payor, mode of payment, payment details, total, lines, participants.', $entry->notes);
    }

    public function test_an_edit_that_changes_nothing_says_so(): void
    {
        $or = $this->receipt();

        $this->save($or, ['payees' => ['A']])->assertSessionHas('status');

        $this->assertSame('Saved with no change.', DB::table('audit_log')->where('event_type', 'or_edit')->value('notes'));
    }

    public function test_putting_the_date_back_clears_the_modified_flag(): void
    {
        $or = $this->receipt();
        $this->save($or, ['or_date' => '2026-07-09']);
        $this->save($or, ['or_date' => '2026-07-01']);

        $this->assertFalse($or->refresh()->or_date_modified);
    }

    public function test_a_payment_mode_keeps_only_its_own_details(): void
    {
        $or = $this->receipt();
        $this->save($or, ['trans_type' => 2, 'chk_bank' => 'LBP', 'chk_no' => '123', 'chk_date' => '2026-06-30', 'lddap_no' => 'stale', 'lddap_date' => '2026-06-30'])->assertSessionHas('status');

        $or->refresh();
        $this->assertSame('LBP', $or->chk_bank);
        $this->assertNull($or->lddap_no);

        $this->save($or, ['trans_type' => 1, 'chk_bank' => 'LBP']);
        $or->refresh();
        $this->assertNull($or->chk_bank);
        $this->assertNull($or->chk_date);
    }

    public function test_a_mode_without_its_details_is_refused_and_nothing_is_saved(): void
    {
        $or = $this->receipt();

        foreach ([2 => 'Drawee Bank is required for check payments.', 3 => 'MO Number is required for money order payments.', 4 => 'LDDAP Number is required for LDDAP payments.', 5 => 'EFT Source is required for EFT payments.'] as $mode => $message) {
            $this->save($or, ['trans_type' => $mode, 'payor' => 'CHANGED'])->assertSessionHas('error', $message);
        }
        $this->assertSame('DOE, JANE', $or->refresh()->payor);
    }

    public function test_the_or_number_can_change_but_not_to_one_already_used(): void
    {
        $this->range('0001', '0099');
        $or = $this->receipt('0001');
        $this->receipt('0002');

        $this->save($or, ['or_no' => '0002'])->assertSessionHas('error', 'OR number 0002 already exists. Use a different number.');
        $this->assertSame('0001', $or->refresh()->or_no);

        $this->save($or, ['or_no' => '0009'])->assertSessionHas('status');
        $this->assertSame('0009', $or->refresh()->or_no);
        $this->assertSame(['0009'], $or->items()->pluck('or_no')->unique()->values()->all());

        $this->save($or, ['payor' => 'someone else'])->assertSessionHas('status'); // same number: no number change on record
        $entry = DB::table('audit_log')->where('event_type', 'or_number_manual')->sole();
        $this->assertSame([['or_no' => '0001'], '0009', $or->id], [json_decode($entry->old_value, true), json_decode($entry->new_value, true)['or_no'], json_decode($entry->new_value, true)['or_id']]);
    }

    private function range(string $start, ?string $end, int $active = 1): void
    {
        DB::table('or_number_ranges')->insert(['office_id' => self::homeOffice(), 'range_start' => $start, 'range_end' => $end, 'current_no' => $start, 'is_active' => $active, 'created_by' => 'T']);
    }

    public function test_a_changed_number_must_fit_one_of_the_offices_ranges(): void
    {
        $this->range('0001', '0050', 0);   // an earlier booklet
        $this->range('0101', '0150');
        $or = $this->receipt('0001');

        $this->save($or, ['or_no' => 'ABC-9'])->assertSessionHas('error', 'OR number ABC-9 is not valid: use digits only.');
        $this->save($or, ['or_no' => '0099'])->assertSessionHas('error', "OR number 0099 is not in any of the office's OR number ranges. Check the number on the printed receipt.");
        $this->save($or, ['or_no' => '9'])->assertSessionHas('error', 'OR number 9 is not written the way its range writes its numbers. Use 0009.');
        $this->assertSame('0001', $or->refresh()->or_no);

        $this->save($or, ['or_no' => '0009'])->assertSessionHas('status');
        $this->assertSame('0009', $or->refresh()->or_no);
    }

    public function test_a_range_of_another_office_does_not_count(): void
    {
        $other = DB::table('offices')->insertGetId(['office_name' => 'Samar', 'imis_code' => 'SFO', 'office_address' => 'A', 'contact_details' => 'N/A']);
        $this->range('0001', '0050');
        DB::table('or_number_ranges')->update(['office_id' => $other]);
        $or = $this->receipt('0001');

        $this->save($or, ['or_no' => '0009'])->assertSessionHas('error');
        $this->assertSame('0001', $or->refresh()->or_no);
    }

    public function test_a_number_outside_every_range_may_stay_when_it_is_not_changed(): void
    {
        $or = $this->receipt('7777');

        $this->save($or, ['payor' => 'someone else'])->assertSessionHas('status');
        $this->assertSame('SOMEONE ELSE', $or->refresh()->payor);
    }

    public function test_a_number_taken_from_the_recycled_pool_leaves_it(): void
    {
        $this->range('0001', '0050');
        DB::table('recycled_or_numbers')->insert(['office_id' => self::homeOffice(), 'or_no' => '0009', 'recycled_at' => now(), 'recycled_by' => 'T']);

        $this->save($this->receipt('0001'), ['or_no' => '0009'])->assertSessionHas('status');
        $this->assertDatabaseCount('recycled_or_numbers', 0);
    }

    public function test_an_amount_without_an_account_code_is_refused_not_dropped(): void
    {
        $or = $this->receipt();
        $line = $this->form($or)['items'][0];

        $this->save($or, ['items' => [$line, ['code' => '', 'amount' => 500]]])
            ->assertSessionHas('error', 'Line 2 has an amount but no account code. Choose the account code or remove the line.');
        $this->assertSame('100.00', $or->refresh()->total);

        $this->save($or, ['items' => [$line, ['code' => '', 'amount' => '']]])->assertSessionHas('status'); // a blank line is still left out
        $this->assertSame(1, $or->items()->count());
    }

    public function test_a_future_date_is_refused_and_today_is_fine(): void
    {
        $or = $this->receipt();

        $this->save($or, ['or_date' => now()->addDay()->toDateString()])->assertSessionHasErrors(['or_date' => 'The OR date cannot be after today.']);
        $this->save($or, ['or_date' => now()->toDateString()])->assertSessionHasNoErrors()->assertSessionHas('status');
    }

    public function test_a_cancelled_or_imported_receipt_cannot_be_edited(): void
    {
        $cancelled = $this->receipt('0001');
        $cancelled->forceFill(['is_cancelled' => 1])->save();
        $imported = $this->receipt('0002');
        $batch = DB::table('legacy_import_batches')->insertGetId(['batch_code' => 'LI-1', 'source_name' => 'x', 'source_sha256' => str_repeat('a', 64), 'source_size' => 1, 'created_by' => 'T']);
        DB::table('legacy_import_records')->insert(['header_id' => $imported->id, 'or_no' => '0002', 'fingerprint' => str_repeat('b', 64), 'batch_id' => $batch]);

        $this->save($cancelled, ['payor' => 'NEW'])->assertSessionHas('error', 'A cancelled OR cannot be edited.');
        $this->save($imported, ['payor' => 'NEW'])->assertSessionHas('error');
        $this->get("/or/{$cancelled->id}/edit")->assertRedirect("/or/{$cancelled->id}");
        $this->get("/or/{$imported->id}/edit")->assertRedirect("/or/{$imported->id}");
        $this->assertSame(['DOE, JANE', 'DOE, JANE'], [$cancelled->refresh()->payor, $imported->refresh()->payor]);
    }

    public function test_changing_to_a_fund_the_office_may_not_use_is_refused_but_keeping_the_own_fund_is_fine(): void
    {
        $office = DB::table('offices')->insertGetId(['office_name' => 'Field', 'office_address' => 'a', 'contact_details' => 'c', 'funds_configured' => 1]);
        DB::table('office_funds')->insert(['office_id' => $office, 'fund_no' => '01', 'is_default' => 1]);
        $this->user->forceFill(['office_id' => $office])->save();
        $or = $this->receipt('0001', '02');
        DB::table('or_headers')->update(['office_id' => $office]);
        DB::table('or_items')->update(['office_id' => $office]);

        $this->save($or)->assertSessionHas('status'); // fund 02 is not active for the office, but it is the receipt's own
        $this->save($or, ['fund_no' => '01', 'items' => [['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => '', 'amount' => 5, 'qty' => 1]]])->assertSessionHas('status');
        $this->assertSame('01', $or->refresh()->fund_no);

        $this->save($or, ['fund_no' => '02'])->assertSessionHas('error'); // back to 02 is a change TO a fund the office lacks
        $this->assertSame('01', $or->refresh()->fund_no);
    }

    public function test_the_edit_form_offers_the_own_fund_plus_those_the_office_may_use(): void
    {
        $office = DB::table('offices')->insertGetId(['office_name' => 'Field', 'office_address' => 'a', 'contact_details' => 'c', 'funds_configured' => 1]);
        DB::table('office_funds')->insert(['office_id' => $office, 'fund_no' => '01', 'is_default' => 0]);
        $this->user->forceFill(['office_id' => $office])->save();
        $or = $this->receipt('0001', '02');
        DB::table('or_headers')->update(['office_id' => $office]);
        DB::table('or_items')->update(['office_id' => $office]);

        $props = $this->actingAs($this->user)->get("/or/{$or->id}/edit")->viewData('page')['props'];

        $this->assertSame(['01', '02'], array_column($props['funds'], 'fund_no'));
    }

    public function test_a_fee_that_brings_others_gets_them_added_once_and_only_in_fund_02(): void
    {
        $or = $this->receipt();
        $exam = ['code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'EXAM FEE', 'amount' => 500, 'qty' => 1];

        $this->save($or, ['items' => [$exam]]);
        $lines = $or->items()->orderBy('id')->get();
        $this->assertSame(['500', '628-06-01', '680'], $lines->pluck('code')->all());
        $this->assertSame(['user', 'system', 'system'], $lines->pluck('origin')->all());
        $this->assertSame('580.00', $or->refresh()->total);

        // Saved again as the form returns it: no duplicates, and the saved amounts stand.
        DB::table('preset_fees')->where('code', '680')->update(['amount' => 99]);
        $this->save($or, ['items' => $lines->map(fn ($l) => ['code' => $l->code, 'nature' => $l->nature, 'descript' => $l->descript, 'amount' => $l->amount, 'origin' => $l->origin, 'qty' => 1])->all()]);
        $this->assertSame(3, $or->items()->count());
        $this->assertSame('580.00', $or->refresh()->total);

        // Moved out of fund 02, its automatic lines go.
        $this->save($or, ['fund_no' => '01', 'items' => $or->items->map(fn ($l) => ['code' => $l->code, 'nature' => $l->nature, 'descript' => $l->descript, 'amount' => $l->amount, 'origin' => $l->origin, 'qty' => 1])->all()]);
        $this->assertSame(['500'], $or->items()->pluck('code')->all());
    }

    public function test_a_one_copy_fee_refuses_more_than_one_copy_or_a_bigger_amount(): void
    {
        $or = $this->receipt();
        $line = fn (array $over) => ['items' => [$over + ['code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'EXAM FEE', 'amount' => 500, 'qty' => 1, 'origin' => 'user']]];

        $this->save($or, $line(['qty' => 2]))->assertSessionHas('error', fn ($m) => str_contains($m, 'but 2 copies were entered'));
        $this->save($or, $line(['amount' => 1000]))->assertSessionHas('error', fn ($m) => str_contains($m, 'cannot be more than one copy, ₱500.00'));
        $this->save($or, $line(['descript' => 'EXAM FEE (3 copies)']))->assertSessionHas('error', fn ($m) => str_contains($m, 'its description says 3 copies'));
        $this->assertSame('100.00', $or->refresh()->total);
    }

    public function test_a_saved_line_that_comes_back_unchanged_keeps_what_it_was_issued_with(): void
    {
        $or = $this->receipt();
        OrItem::where('header_id', $or->id)->update(['code' => '500', 'amount' => 1000, 'descript' => 'EXAM FEE (2 copies)']); // issued before the fee became one-copy

        $this->save($or, ['items' => [['code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'EXAM FEE (2 copies)', 'amount' => 1000, 'origin' => 'user', 'qty' => 2]]])
            ->assertSessionHas('status');
    }

    public function test_too_many_names_for_a_one_copy_participant_fee_are_refused(): void
    {
        DB::table('preset_fees')->where('code', '500')->update(['need_payee' => 1]);
        $or = $this->receipt();

        $this->save($or, ['items' => [['code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'EXAM FEE', 'amount' => 500, 'qty' => 1]], 'payees' => ['A', 'B']])
            ->assertSessionHas('error', fn ($m) => str_contains($m, '2 participant names, but its fee allows one copy only'));
    }

    public function test_an_over_long_description_is_refused_not_cut(): void
    {
        $or = $this->receipt();

        $this->save($or, ['items' => [['code' => '100', 'nature' => 'N', 'descript' => str_repeat('x', 101), 'amount' => 5, 'qty' => 1]]])
            ->assertSessionHas('error', 'Line item 1: Description is 101 characters. The maximum is 100. Please shorten it by 1 character(s).');
    }

    public function test_the_form_is_checked_at_the_door(): void
    {
        $or = $this->receipt();

        $this->save($or, ['payor' => ''])->assertSessionHasErrors('payor');
        $this->save($or, ['or_date' => 'tomorrow'])->assertSessionHasErrors('or_date');
        $this->save($or, ['trans_type' => 9])->assertSessionHasErrors('trans_type');
        $this->save($or, ['items' => []])->assertSessionHasErrors('items');
        $this->save($or, ['items' => [['code' => '100', 'amount' => -1]]])->assertSessionHasErrors('items.0.amount');
        $this->save($or, ['items' => [['code' => '', 'amount' => 0]]])->assertSessionHas('error', 'At least one line item is required.');
        $this->save($or, ['fund_no' => '99'])->assertSessionHas('error', 'Invalid fund selected.');
    }

    public function test_the_edit_page_derives_copies_and_the_codes_endpoint_lists_a_funds_fees(): void
    {
        $or = $this->receipt();
        $items = $this->actingAs($this->user)->get("/or/{$or->id}/edit")->assertOk()->viewData('page')['props']['or']['items'];
        $this->assertSame(1, $items[0]['qty']);

        OrItem::where('header_id', $or->id)->update(['descript' => 'CERTIFICATION (3 copies)', 'amount' => 300]);
        $this->assertSame(3, $this->get("/or/{$or->id}/edit")->viewData('page')['props']['or']['items'][0]['qty']);

        $codes = $this->getJson('/or/codes?fund_no=02')->assertOk()->json();
        $exam = collect($codes)->firstWhere('code', '500');
        $this->assertSame(['price' => 500, 'multi' => false], ['price' => $exam['price'], 'multi' => $exam['multi']]);
        $this->assertSame(['100'], array_column($this->getJson('/or/codes?fund_no=01')->json(), 'code'));
    }

    public function test_the_page_offers_edit_only_where_it_applies_and_guests_are_sent_to_sign_in(): void
    {
        $or = $this->receipt();
        $this->assertTrue($this->actingAs($this->user)->get("/or/{$or->id}")->viewData('page')['props']['actions']['edit']);

        $this->app['auth']->guard()->logout();
        $this->get("/or/{$or->id}/edit")->assertRedirect('/login');
        $this->putJson("/or/{$or->id}", [])->assertUnauthorized();
        $this->put("/or/{$or->id}", [])->assertRedirect('/login');
        $this->getJson('/or/codes?fund_no=01')->assertUnauthorized();
    }
}
