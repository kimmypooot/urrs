<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditEntry;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\AccountCodeSeries;
use App\Services\Classifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->administrator()->create();
        $this->actingAs($this->admin);
        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
    }

    private function code(string $fund = '01', string $code = '100', string $nature = 'FEE'): void
    {
        DB::table('account_codes')->insert(['fund_no' => $fund, 'code' => $code, 'nature' => $nature]);
    }

    private function category(string $name = 'TRUST'): int
    {
        return (int) DB::table('collection_categories')->insertGetId(['name' => $name, 'sort_order' => 1]);
    }

    public function test_an_officer_cannot_open_any_maintenance_page(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/maintenance/funds', '/maintenance/codes', '/maintenance/fees', '/maintenance/classifications', '/office', '/settings'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_the_collecting_officer_keeps_signatories_but_an_alternate_cashier_cannot(): void
    {
        $this->actingAs(User::factory()->create())->get('/maintenance/signatories')->assertOk();
        $this->actingAs(User::factory()->create(['role' => UserRole::AlternateCashier]))->get('/maintenance/signatories')->assertForbidden();
    }

    public function test_an_officer_manages_the_or_ranges_they_hold(): void
    {
        $this->actingAs(User::factory()->create())->get('/maintenance/or-ranges')->assertOk();
    }

    public function test_every_page_renders_for_an_administrator(): void
    {
        $this->code();

        foreach (['/maintenance/funds', '/maintenance/codes', '/maintenance/fees', '/maintenance/signatories', '/maintenance/or-ranges', '/maintenance/classifications', '/office', '/office/create', '/settings'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_a_fund_is_added_edited_and_audited_and_a_duplicate_is_refused(): void
    {
        $this->post('/maintenance/funds', ['fund_no' => 'a5', 'fund_desc' => 'NEW FUND'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('funds', ['fund_no' => 'A5', 'fund_desc' => 'NEW FUND']);
        $this->post('/maintenance/funds', ['fund_no' => 'A5', 'fund_desc' => 'AGAIN'])->assertSessionHasErrors('fund_no');

        $this->put('/maintenance/funds/A5', ['fund_desc' => 'RENAMED', 'fund_acct' => '9-9'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('funds', ['fund_no' => 'A5', 'fund_desc' => 'RENAMED', 'fund_acct' => '9-9']);
        $this->assertSame(['record_add', 'record_edit'], AuditEntry::where('table_name', 'funds')->orderBy('id')->pluck('event_type')->all());
    }

    public function test_a_fund_with_receipts_codes_or_an_office_cannot_be_deleted(): void
    {
        $this->code();
        $this->delete('/maintenance/funds/01')->assertSessionHas('error');
        DB::table('account_codes')->delete();

        OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => '1', 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        $this->delete('/maintenance/funds/01')->assertSessionHas('error');
        $this->assertDatabaseHas('funds', ['fund_no' => '01']);

        Fund::forceCreate(['fund_no' => '07', 'fund_desc' => 'EMPTY', 'fund_acct' => '']);
        $this->delete('/maintenance/funds/07')->assertSessionHas('status');
        $this->assertDatabaseMissing('funds', ['fund_no' => '07']);
    }

    public function test_an_account_code_checks_its_classification_pair(): void
    {
        $cat = $this->category();
        $sub = DB::table('collection_subcategories')->insertGetId(['category_id' => $cat, 'name' => 'FEES', 'sort_order' => 1]);

        // A category that has subcategories needs one; a subcategory needs its own category.
        $this->post('/maintenance/codes', ['fund_no' => '01', 'code' => '614-01', 'nature' => 'X', 'category_id' => $cat])->assertSessionHasErrors('category_id');
        $this->post('/maintenance/codes', ['fund_no' => '01', 'code' => '614-01', 'nature' => 'X', 'subcategory_id' => $sub])->assertSessionHasErrors('category_id');
        $this->assertDatabaseCount('account_codes', 0);

        $this->post('/maintenance/codes', ['fund_no' => '01', 'code' => '614-01', 'nature' => 'X', 'category_id' => $cat, 'subcategory_id' => $sub])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_codes', ['fund_no' => '01', 'code' => '614-01', 'category_id' => $cat, 'subcategory_id' => $sub]);

        $this->post('/maintenance/codes', ['fund_no' => '01', 'code' => '614-01', 'nature' => 'X'])->assertSessionHasErrors('code');
    }

    public function test_a_code_is_unclassified_when_none_is_chosen_and_deleting_it_removes_its_fee(): void
    {
        $this->post('/maintenance/codes', ['fund_no' => '01', 'code' => '200', 'nature' => 'PLAIN'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_codes', ['code' => '200', 'category_id' => null]);

        $this->post('/maintenance/fees', ['fund_no' => '01', 'code' => '200', 'shrt_desc' => 'Plain', 'amount' => '50']);
        $this->delete('/maintenance/codes', ['fund_no' => '01', 'code' => '200'])->assertSessionHas('status');
        $this->assertDatabaseMissing('preset_fees', ['code' => '200']);
        $this->assertDatabaseMissing('account_codes', ['code' => '200']);
    }

    public function test_a_code_used_on_a_receipt_cannot_be_deleted(): void
    {
        $this->code();
        $or = OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => '1', 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        DB::table('or_items')->insert(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => '1', 'or_date' => '2026-01-02', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'code' => '100', 'nature' => 'FEE', 'descript' => 'FEE', 'amount' => 1]);

        $this->delete('/maintenance/codes', ['fund_no' => '01', 'code' => '100'])->assertSessionHas('error');
        $this->assertDatabaseHas('account_codes', ['code' => '100']);
    }

    public function test_a_preset_fee_is_added_then_updated_not_duplicated_and_fund_02_flags_stay_in_fund_02(): void
    {
        $this->code();
        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'FISCAL', 'fund_acct' => '']);
        $this->code('02', '300', 'FISCAL FEE');

        $this->post('/maintenance/fees', ['fund_no' => '01', 'code' => '100', 'shrt_desc' => 'First', 'amount' => '10', 'with_legal_research' => true, 'with_photo_capture' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('preset_fees', ['fund_no' => '01', 'code' => '100', 'shrt_desc' => 'First', 'with_legal_research' => 0, 'with_photo_capture' => 0]);

        $this->post('/maintenance/fees', ['fund_no' => '01', 'code' => '100', 'shrt_desc' => 'Second', 'amount' => '20'])->assertSessionHas('status');
        $this->assertSame(1, DB::table('preset_fees')->where('code', '100')->count());
        $this->assertDatabaseHas('preset_fees', ['code' => '100', 'shrt_desc' => 'Second', 'amount' => 20]);

        $this->post('/maintenance/fees', ['fund_no' => '02', 'code' => '300', 'shrt_desc' => 'Fiscal', 'amount' => '0', 'with_legal_research' => true, 'allow_multiple_copies' => false]);
        $this->assertDatabaseHas('preset_fees', ['code' => '300', 'with_legal_research' => 1, 'with_photo_capture' => 0, 'allow_multiple_copies' => 0]);
    }

    public function test_editing_a_fee_also_updates_the_code_description_and_classification(): void
    {
        $this->code();
        $cat = $this->category();
        $this->post('/maintenance/fees', ['fund_no' => '01', 'code' => '100', 'shrt_desc' => 'Fee', 'amount' => '5']);

        $this->put('/maintenance/fees', ['fund_no' => '01', 'code' => '100', 'nature' => 'NEW NATURE', 'shrt_desc' => 'Fee 2', 'amount' => '7', 'category_id' => $cat])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_codes', ['code' => '100', 'nature' => 'NEW NATURE', 'category_id' => $cat]);
        $this->assertDatabaseHas('preset_fees', ['code' => '100', 'shrt_desc' => 'Fee 2']);
    }

    public function test_a_fee_for_an_unknown_code_is_refused(): void
    {
        $this->post('/maintenance/fees', ['fund_no' => '01', 'code' => 'NOPE', 'shrt_desc' => 'X', 'amount' => '1'])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('preset_fees', 0);
    }

    private function seminars(array $suffixes, string $nature = 'SEMINAR FEES'): void
    {
        Fund::forceCreate(['fund_no' => '03', 'fund_desc' => 'TRAINING', 'fund_acct' => '']);
        $this->code('03', '622-01', $nature);
        foreach ($suffixes as $n) {
            $this->code('03', "622-01-{$n}", $nature);
        }
    }

    private function newCode(string $code, array $over = [])
    {
        return $this->post('/maintenance/fees', $over + ['fund_no' => '03', 'new_code' => true, 'nature' => 'SEMINAR FEES', 'code' => $code, 'shrt_desc' => 'TRAINING', 'amount' => '100']);
    }

    private function suggested(): ?string
    {
        return AccountCodeSeries::find('03', 'SEMINAR FEES')['next'] ?? null;
    }

    public function test_the_next_code_of_a_series_is_suggested_by_number_in_its_usual_style(): void
    {
        $this->seminars(['1', '2', '3', '4', '5', '6', '7', '08']);
        $this->assertSame('622-01-9', $this->suggested());
        $this->get('/maintenance/fees')->assertInertia(fn ($page) => $page->has('series', 1)->where('series.0.next', '622-01-9')->where('series.0.last', '622-01-08')->missing('series.0.used'));

        $this->code('03', '622-01-9', 'SEMINAR FEES');
        $this->code('03', '622-01-10', 'REWORDED ON ITS OWN');   // still a number of the series
        $this->assertSame('622-01-11', $this->suggested());
    }

    public function test_a_gap_is_not_offered_and_a_number_on_a_receipt_counts_as_used(): void
    {
        $this->seminars(['1', '2', '5']);
        $this->assertSame('622-01-6', $this->suggested());

        $or = OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => '1', 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '03', 'fund_desc' => 'T', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        DB::table('or_items')->insert(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => '1', 'or_date' => '2026-01-02', 'fund_no' => '03', 'fund_desc' => 'T', 'code' => '622-01-7', 'nature' => 'SEMINAR FEES', 'amount' => 1]);
        $this->assertSame('622-01-8', $this->suggested());
    }

    public function test_codes_without_a_reliable_pattern_get_no_suggestion(): void
    {
        $this->seminars(['1']);
        $this->assertNull($this->suggested(), 'one code is not a pattern');
        $this->code('03', '622-01-A', 'SEMINAR FEES');
        $this->code('03', '622-01-2', 'SEMINAR FEES');
        $this->assertNull($this->suggested(), 'a lettered code');
        DB::table('account_codes')->where('code', '622-01-A')->delete();
        $this->assertSame('622-01-3', $this->suggested());

        DB::table('account_codes')->where('code', 'like', '622-01-%')->delete();
        $this->code('03', '622-01-01', 'SEMINAR FEES');
        $this->code('03', '622-01-02', 'SEMINAR FEES');
        $this->assertNull($this->suggested(), 'a zero-padded series');

        foreach (['614-12' => 'OTHER', '614-12-1' => 'EVALUATION', '614-12-2' => 'PROCESSING', '642-01' => 'ROOM A', '642-02' => 'ROOM B'] as $code => $nature) {
            $this->code('03', $code, $nature);
        }
        $this->assertSame([], AccountCodeSeries::all());
        $this->newCode('622-01-3')->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('account_codes', ['code' => '622-01-3']);
    }

    public function test_the_new_code_and_its_fee_are_saved_together(): void
    {
        $this->seminars(['1', '2']);
        $cat = $this->category();

        $this->newCode('622-01-3', ['category_id' => $cat, 'or_description' => " Orientation   on the ORA \r\n(May 4-7, 2026) "])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_codes', ['fund_no' => '03', 'code' => '622-01-3', 'nature' => 'SEMINAR FEES', 'category_id' => $cat]);
        $this->assertDatabaseHas('preset_fees', ['fund_no' => '03', 'code' => '622-01-3', 'or_description' => "Orientation on the ORA\n(May 4-7, 2026)"]);
        $this->assertSame(2, DB::table('audit_log')->where('record_key', '03:622-01-3')->count());
    }

    public function test_any_new_code_but_the_next_is_refused_and_nothing_is_saved(): void
    {
        $this->seminars(['1', '2', '08']);
        DB::table('preset_fees')->insert(['fund_no' => '03', 'code' => '622-01-2', 'shrt_desc' => 'KEEP ME', 'amount' => 1]);

        foreach (['622-01-2', '622-01-8', '622-01-10', '622-01-09', '622-02-1', '999'] as $code) {
            $this->newCode($code)->assertSessionHasErrors(['code' => "{$code} is not the next code of this nature. The next is 622-01-9. Nothing was saved; check the code and save again."]);
        }
        $this->actingAs(User::factory()->create());
        $this->newCode('622-01-9')->assertForbidden();
        $this->assertSame(4, DB::table('account_codes')->count());
        $this->assertSame(['KEEP ME'], DB::table('preset_fees')->pluck('shrt_desc')->all());
    }

    public function test_add_account_code_takes_only_the_next_code_of_a_series(): void
    {
        $this->seminars(['1', '2']);
        $cat = $this->category();
        DB::table('account_codes')->where('code', '622-01')->update(['category_id' => $cat]);
        $this->get('/maintenance/codes')->assertInertia(fn ($page) => $page->where('series.0.next', '622-01-3')->where('series.0.category_id', $cat)->missing('series.0.used')
            ->where('natures.0.nature', 'SEMINAR FEES')->where('natures.0.codes', 3));

        $add = fn (string $code, string $nature = 'seminar  fees') => $this->post('/maintenance/codes', ['fund_no' => '03', 'code' => $code, 'nature' => $nature]);
        foreach (['622-01-2', '622-01-4', '999'] as $other) {
            $add($other)->assertSessionHasErrors('code');
        }
        $this->assertSame(3, DB::table('account_codes')->count());

        $add('622-01-3')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_codes', ['code' => '622-01-3', 'nature' => 'SEMINAR FEES']);
        $this->assertSame(1, DB::table('audit_log')->where('record_key', '03:622-01-3')->count());

        // Any other nature keeps a typed code.
        $add('700', 'SOMETHING NEW')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_codes', ['code' => '700', 'nature' => 'SOMETHING NEW']);
    }

    public function test_the_default_or_description_is_edited_cleared_and_limited(): void
    {
        $this->code();
        $this->code('01', '613-01', 'CERTIFICATION');
        $fee = ['fund_no' => '01', 'code' => '100', 'nature' => 'FEE', 'shrt_desc' => 'Fee', 'amount' => '5'];

        $this->post('/maintenance/fees', $fee + ['or_description' => str_repeat('x', 100)])->assertSessionHasNoErrors();
        $this->put('/maintenance/fees', $fee + ['or_description' => str_repeat('x', 101)])->assertSessionHasErrors('or_description');
        $this->put('/maintenance/fees', $fee + ['or_description' => 'Shorter'])->assertSessionHasNoErrors();
        $this->assertSame('Shorter', DB::table('preset_fees')->value('or_description'));
        $this->put('/maintenance/fees', $fee + ['or_description' => ' '])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('preset_fees')->value('or_description'));

        // A 613-series description also carries "(N copies)".
        $this->post('/maintenance/fees', ['code' => '613-01', 'or_description' => str_repeat('x', 87)] + $fee)->assertSessionHasErrors('or_description');
        $this->post('/maintenance/fees', ['code' => '613-01', 'or_description' => str_repeat('x', 86)] + $fee)->assertSessionHasNoErrors();
    }

    public function test_signatories_are_removed_by_hiding_them_and_defaults_are_saved(): void
    {
        $this->post('/maintenance/signatories', ['signat_name' => ' JUAN DELA CRUZ ', 'designation' => 'Cashier II'])->assertSessionHasNoErrors();
        $id = DB::table('signatories')->value('id');
        $this->assertDatabaseHas('signatories', ['signat_name' => 'JUAN DELA CRUZ']);

        $this->post('/maintenance/signatories/defaults', ['prepared_by' => 'JUAN DELA CRUZ', 'approved_by' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('settings', ['setting_key' => 'signatory_prepared_by@'.self::homeOffice(), 'setting_value' => 'JUAN DELA CRUZ']);
        $this->post('/maintenance/signatories/defaults', ['prepared_by' => 'SOMEONE ELSE'])->assertSessionHasErrors('prepared_by');

        $this->delete("/maintenance/signatories/{$id}")->assertSessionHas('status');
        $this->assertDatabaseHas('signatories', ['id' => $id, 'is_active' => 0]);
        $this->put("/maintenance/signatories/{$id}", ['signat_name' => 'X', 'designation' => 'Y'])->assertNotFound();
    }

    public function test_a_new_or_range_waits_and_its_counter_skips_numbers_already_on_receipts(): void
    {
        foreach (['0005', '0006'] as $no) {
            OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        }
        $this->post('/maintenance/or-ranges', ['range_start' => '0001', 'range_end' => '0004'])->assertSessionHasNoErrors();
        $this->post('/maintenance/or-ranges', ['range_start' => '0005', 'range_end' => '0050'])->assertSessionHas('status');

        $this->assertSame(0, DB::table('or_number_ranges')->where('is_active', 1)->count());
        $this->assertDatabaseHas('or_number_ranges', ['range_start' => '0005', 'current_no' => '0007']);
    }

    public function test_a_used_up_range_cannot_be_activated_and_the_active_one_cannot_be_deleted(): void
    {
        $this->post('/maintenance/or-ranges', ['range_start' => '0001', 'range_end' => '0002']);
        $active = DB::table('or_number_ranges')->value('id');
        $this->post("/maintenance/or-ranges/{$active}/activate", ['active_id' => null])->assertSessionHas('status');
        $this->delete("/maintenance/or-ranges/{$active}")->assertSessionHas('error');

        $old = DB::table('or_number_ranges')->insertGetId(['office_id' => self::homeOffice(), 'range_start' => '9001', 'range_end' => '9001', 'current_no' => '9001', 'is_active' => 0, 'is_exhausted' => 1, 'created_by' => 'T']);
        OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => '9001', 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        $this->post("/maintenance/or-ranges/{$old}/activate", ['active_id' => $active, 'reason' => 'x'])->assertSessionHas('error');
        $this->assertDatabaseHas('or_number_ranges', ['id' => $active, 'is_active' => 1]);

        $other = DB::table('or_number_ranges')->insertGetId(['office_id' => self::homeOffice(), 'range_start' => '8001', 'range_end' => '8010', 'current_no' => '8001', 'is_active' => 0, 'created_by' => 'T']);
        $this->post("/maintenance/or-ranges/{$other}/activate", ['active_id' => $active, 'reason' => 'x'])->assertSessionHas('status');
        $this->assertDatabaseHas('or_number_ranges', ['id' => $other, 'is_active' => 1]);
        $this->assertDatabaseHas('or_number_ranges', ['id' => $active, 'is_active' => 0]);
        $this->delete("/maintenance/or-ranges/{$active}")->assertSessionHas('status');
    }

    public function test_the_recompute_moves_the_counter_past_used_numbers_and_marks_a_full_range_used_up(): void
    {
        $id = DB::table('or_number_ranges')->insertGetId(['office_id' => self::homeOffice(), 'range_start' => '1', 'range_end' => '2', 'current_no' => '1', 'is_active' => 1, 'created_by' => 'T']);
        foreach (['1', '2'] as $no) {
            OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        }

        $this->post("/maintenance/or-ranges/{$id}/recompute");
        $this->assertDatabaseHas('or_number_ranges', ['id' => $id, 'is_exhausted' => 1]);
    }

    public function test_categories_and_subcategories_are_named_in_capitals_ordered_and_kept_unique(): void
    {
        $this->post('/maintenance/classifications/category', ['name' => ' trust  fund '])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('collection_categories', ['name' => 'TRUST FUND']);
        $this->post('/maintenance/classifications/category', ['name' => 'Trust Fund'])->assertSessionHasErrors('name');
        $this->post('/maintenance/classifications/category', ['name' => 'unclassified'])->assertSessionHasErrors('name');
        $this->post('/maintenance/classifications/category', ['name' => '123'])->assertSessionHasErrors('name');

        $this->post('/maintenance/classifications/category', ['name' => 'Other', 'after' => '0']);
        $this->assertSame(['OTHER', 'TRUST FUND'], DB::table('collection_categories')->orderBy('sort_order')->pluck('name')->all());

        $cat = DB::table('collection_categories')->where('name', 'TRUST FUND')->value('id');
        $this->post('/maintenance/classifications/subcategory', ['category_id' => $cat, 'name' => 'Fees', 'subtotal' => 'own'])->assertSessionHasNoErrors();
        $this->post('/maintenance/classifications/subcategory', ['category_id' => $cat, 'name' => 'Rents', 'subtotal' => 'new', 'subtotal_new' => 'income'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('collection_subcategories', ['name' => 'RENTS', 'subtotal_group' => 'INCOME']);
        $this->post('/maintenance/classifications/subcategory', ['category_id' => $cat, 'name' => 'Trust Fund', 'subtotal' => 'own'])->assertSessionHasErrors('name');
    }

    public function test_an_edit_made_on_stale_data_is_refused_and_a_used_entry_cannot_be_deactivated(): void
    {
        $cat = $this->category('TRUST');
        $this->put('/maintenance/classifications/category', ['id' => $cat, 'name' => 'RENAMED', 'seen_name' => 'SOMETHING ELSE'])->assertSessionHasErrors('name');
        $this->assertDatabaseHas('collection_categories', ['id' => $cat, 'name' => 'TRUST']);

        $this->put('/maintenance/classifications/category', ['id' => $cat, 'name' => 'RENAMED', 'seen_name' => 'TRUST'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('collection_categories', ['id' => $cat, 'name' => 'RENAMED']);

        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => '1', 'nature' => 'X', 'category_id' => $cat]);
        $this->post('/maintenance/classifications/category/status', ['id' => $cat, 'active' => '0'])->assertSessionHas('error');
        $this->assertDatabaseHas('collection_categories', ['id' => $cat, 'is_active' => 1]);
    }

    public function test_a_shared_subtotal_is_renamed_for_all_its_members(): void
    {
        $cat = $this->category();
        foreach (['A SUB', 'B SUB'] as $i => $name) {
            DB::table('collection_subcategories')->insert(['category_id' => $cat, 'name' => $name, 'sort_order' => $i, 'subtotal_group' => 'SHARED']);
        }

        $this->post('/maintenance/classifications/subtotal', ['category_id' => $cat, 'seen_subtotal' => 'SHARED', 'name' => 'Combined'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('collection_subcategories')->where('subtotal_group', 'COMBINED')->count());

        $this->post('/maintenance/classifications/subtotal', ['category_id' => $cat, 'seen_subtotal' => 'SHARED', 'name' => 'Late'])->assertSessionHasErrors('name');
    }

    public function test_a_pair_is_valid_only_for_an_active_category_and_one_of_its_subcategories(): void
    {
        $cat = $this->category('ONE');
        $other = $this->category('TWO');
        $sub = DB::table('collection_subcategories')->insertGetId(['category_id' => $cat, 'name' => 'S', 'sort_order' => 1]);

        $this->assertNull(Classifications::validatePair(null, null));
        $this->assertNull(Classifications::validatePair($cat, $sub));
        $this->assertNotNull(Classifications::validatePair($other, $sub));
        $this->assertNotNull(Classifications::validatePair(99999, null));
    }

    public function test_an_office_is_added_with_its_funds_and_a_duplicate_name_or_code_is_refused(): void
    {
        $body = ['office_name' => 'RO VIII', 'imis_code' => 'RO8', 'office_address' => 'Tacloban', 'contact_details' => 'N/A', 'status' => 'active', 'fund_mode' => 'selected', 'funds' => ['01'], 'default_fund' => '01'];

        $this->post('/office', $body)->assertSessionHasNoErrors();
        $id = DB::table('offices')->where('office_name', 'RO VIII')->value('id');
        $this->assertDatabaseHas('offices', ['id' => $id, 'imis_code' => 'RO8', 'funds_configured' => 1]);
        $this->assertDatabaseHas('office_funds', ['office_id' => $id, 'fund_no' => '01', 'is_default' => 1]);

        $this->post('/office', ['office_name' => 'ro viii', 'imis_code' => 'RO9'] + $body)->assertSessionHasErrors('office_name');
        $this->post('/office', ['office_name' => 'Another'] + $body)->assertSessionHasErrors('imis_code');
    }

    public function test_office_fund_choices_are_checked(): void
    {
        $body = ['office_name' => 'X', 'office_address' => 'A', 'contact_details' => 'N/A', 'status' => 'active', 'imis_code' => 'XX'];

        $this->post('/office', $body + ['fund_mode' => 'selected', 'funds' => ['01']])->assertSessionHasErrors('default_fund');
        $this->post('/office', $body + ['fund_mode' => 'selected', 'funds' => ['99'], 'default_fund' => '-'])->assertSessionHasErrors('funds');
        $this->post('/office', $body + ['fund_mode' => 'all', 'funds' => ['01']])->assertSessionHasErrors('fund_mode');
        $this->assertDatabaseMissing('offices', ['office_name' => 'X']);

        $this->post('/office', $body + ['fund_mode' => 'selected', 'funds' => [], 'default_fund' => '-'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('offices', ['office_name' => 'X', 'funds_configured' => 1]);
        $this->assertDatabaseCount('office_funds', 0);
    }

    public function test_an_office_with_users_or_receipts_cannot_be_deleted_and_a_free_one_can(): void
    {
        $used = DB::table('offices')->insertGetId(['office_name' => 'BRANCH', 'office_address' => 'A', 'contact_details' => 'N/A', 'imis_code' => 'BR']);
        User::factory()->create(['office_id' => $used]);
        $this->delete("/office/{$used}")->assertSessionHas('error');
        $this->assertDatabaseHas('offices', ['id' => $used, 'is_deleted' => 0]);

        $issued = DB::table('offices')->insertGetId(['office_name' => 'ISSUER', 'office_address' => 'A', 'contact_details' => 'N/A', 'imis_code' => 'IS']);
        DB::table('or_headers')->insert(['or_no' => '0001', 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'P', 'fund_no' => '01', 'fund_desc' => 'F', 'trans_type' => 1, 'col_off' => 'C', 'created_by' => 'u', 'office_id' => $issued]);
        $this->delete("/office/{$issued}")->assertSessionHas('error');

        $free = DB::table('offices')->insertGetId(['office_name' => 'GONE', 'office_address' => 'A', 'contact_details' => 'N/A', 'imis_code' => 'GN']);
        $this->delete("/office/{$free}");
        $this->assertDatabaseHas('offices', ['id' => $free, 'is_deleted' => 1, 'imis_code' => null]);
    }

    public function test_the_imis_code_is_required_for_a_new_office_and_cannot_change_once_set(): void
    {
        $body = ['office_name' => 'NEW', 'office_address' => 'A', 'contact_details' => 'N/A', 'status' => 'active', 'fund_mode' => 'all'];
        $this->post('/office', $body)->assertSessionHasErrors('imis_code');

        $id = DB::table('offices')->insertGetId(['office_name' => 'HOME', 'office_address' => 'A', 'contact_details' => 'N/A', 'imis_code' => 'HM']);
        $this->put("/office/{$id}", ['office_name' => 'HOME', 'imis_code' => 'OTHER'] + $body)->assertSessionHasErrors('imis_code');
        $this->put("/office/{$id}", ['office_name' => 'HOME 2', 'imis_code' => 'HM'] + $body)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('offices', ['id' => $id, 'office_name' => 'HOME 2', 'imis_code' => 'HM']);
    }

    public function test_settings_are_saved_and_validated(): void
    {
        $office = $this->homeOffice();
        $ok = ['office_id' => $office, 'agency_name' => 'CSC RO VIII', 'low_or_number_alert' => 25, 'low_or_alert_frequency' => 3, 'lx300_printer' => '\\\\localhost\\LX300', 'or_print_confirm' => false, 'legacy_cutoff_date' => '2025-12-31'];

        $this->put('/settings', $ok)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('settings', ['setting_key' => 'agency_name', 'setting_value' => 'CSC RO VIII']);
        $this->assertDatabaseHas('settings', ['setting_key' => "low_or_number_alert@{$office}", 'setting_value' => '25']);
        $this->assertDatabaseHas('settings', ['setting_key' => "or_print_confirm@{$office}", 'setting_value' => '0']);
        $this->assertDatabaseHas('settings', ['setting_key' => "legacy_cutoff_date@{$office}", 'setting_value' => '2025-12-31']);
        $this->get("/settings?office_id={$office}")->assertInertia(fn ($page) => $page->where('values.low_or_number_alert', 25)->where('values.or_print_confirm', false));

        foreach ([['low_or_number_alert', 0], ['low_or_number_alert', 1000], ['low_or_alert_frequency', 'x'], ['lx300_printer', 'a;b'], ['legacy_cutoff_date', now()->addDay()->toDateString()], ['legacy_cutoff_date', '2026-02-30']] as [$key, $bad]) {
            $this->put('/settings', [$key => $bad] + $ok)->assertSessionHasErrors($key);
        }
        $this->assertDatabaseHas('settings', ['setting_key' => "low_or_number_alert@{$office}", 'setting_value' => '25']);
    }

    public function test_a_blank_cutoff_clears_it_and_the_change_is_audited_with_its_old_value(): void
    {
        $office = $this->homeOffice();
        $base = ['office_id' => $office, 'agency_name' => '', 'low_or_number_alert' => 10, 'low_or_alert_frequency' => 1, 'lx300_printer' => 'LX-300', 'or_print_confirm' => true];
        $this->put('/settings', $base + ['legacy_cutoff_date' => '2025-01-01']);
        $this->put('/settings', $base + ['legacy_cutoff_date' => ''])->assertSessionHas('status');

        $this->assertDatabaseHas('settings', ['setting_key' => "legacy_cutoff_date@{$office}", 'setting_value' => '']);
        $entry = AuditEntry::where('table_name', 'settings')->latest('id')->first();
        $this->assertSame('2025-01-01', json_decode($entry->old_value, true)['legacy_cutoff_date']);
    }
}
