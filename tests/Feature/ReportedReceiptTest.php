<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Changing a receipt that a saved report or deposit already counts is allowed, but never unnoticed. */
class ReportedReceiptTest extends TestCase
{
    use RefreshDatabase;

    private int $office;

    private int $other;

    private OrHeader $or;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['01', '02'] as $fund) {
            Fund::forceCreate(['fund_no' => $fund, 'fund_desc' => 'F'.$fund, 'fund_acct' => 'A']);
            DB::table('account_codes')->insert(['fund_no' => $fund, 'code' => '100', 'nature' => 'GENERAL FEE']);
        }
        [$this->office, $this->other] = array_map(fn ($name) => DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $name, 'office_address' => 'A', 'contact_details' => 'N/A']), ['Leyte', 'Samar']);
        $this->actingAs(User::factory()->administrator()->create(['office_id' => $this->office]));
        $this->or = OrHeader::forceCreate([
            'office_id' => $this->office, 'or_no' => '0001', 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'P', 'fund_no' => '01', 'fund_desc' => 'F01',
            'total' => 150, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        DB::table('or_items')->insert(['header_id' => $this->or->id, 'office_id' => $this->office, 'or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '01', 'fund_desc' => 'F01', 'code' => '100', 'nature' => 'GENERAL FEE', 'amount' => 150]);
    }

    private function dcar(string $date, ?int $office = null): void
    {
        DB::table('dcar_reports')->insert(['office_id' => $office ?? $this->office, 'collection_date' => $date, 'prepared_by' => 'T']);
    }

    private function deposit(string $date, string $fund, int $deleted = 0): void
    {
        DB::table('collection_deposits')->insert(['office_id' => $this->office, 'collection_date' => $date, 'fund_no' => $fund, 'deposit_date' => $date, 'mode_code' => DB::table('deposit_modes')->value('code'), 'amount' => 1, 'created_by' => 'T', 'is_deleted' => $deleted]);
    }

    private function save(array $over = [])
    {
        return $this->put("/or/{$this->or->id}", $over + [
            'or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '01', 'payor' => 'CHANGED', 'col_off' => 'X', 'trans_type' => 1,
            'items' => [['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => '', 'amount' => 150, 'qty' => 1]], 'payees' => [],
        ]);
    }

    private function reported(): array
    {
        return $this->get("/or/{$this->or->id}/edit")->assertOk()->viewData('page')['props']['reported'];
    }

    public function test_an_edit_of_a_reported_receipt_is_held_until_confirmed_and_then_recorded(): void
    {
        $this->dcar('2026-07-01');

        $this->save()->assertSessionHasErrors(['reported' => 'DCAR for Jul 1, 2026']);
        $this->assertSame('P', $this->or->fresh()->payor);
        $this->assertDatabaseCount('audit_log', 0);

        $this->save(['confirm_reported' => true])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame('CHANGED', $this->or->fresh()->payor);
        $entry = DB::table('audit_log')->sole();
        $this->assertSame('Changed: payor. Already reported.', $entry->notes);
        $this->assertSame(['DCAR for Jul 1, 2026'], json_decode($entry->new_value, true)['already_reported']);
    }

    public function test_an_edit_of_an_unreported_receipt_asks_nothing(): void
    {
        $this->dcar('2026-07-02');
        $this->dcar('2026-07-01', $this->other);
        $this->deposit('2026-07-01', '02');
        $this->deposit('2026-07-01', '01', 1);
        DB::table('raaf_reports')->insert(['office_id' => $this->office, 'date_from' => '2026-07-02', 'date_to' => '2026-07-20', 'created_by' => 'T']);

        $this->assertSame([], $this->reported());
        $this->save()->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame('Changed: payor.', DB::table('audit_log')->value('notes'));
    }

    public function test_the_edit_page_names_every_report_that_counts_the_receipt(): void
    {
        $this->dcar('2026-07-01');
        $this->deposit('2026-07-01', '01');
        $this->deposit('2026-07-01', '01');
        DB::table('raaf_reports')->insert(['office_id' => $this->office, 'date_from' => '2026-06-21', 'date_to' => '2026-07-01', 'created_by' => 'T']);

        $this->assertSame(['DCAR for Jul 1, 2026', 'Deposit of Fund 01 collections for Jul 1, 2026', 'RAAF for Jun 21, 2026 to Jul 1, 2026'], $this->reported());
    }

    public function test_moving_a_receipt_into_a_reported_date_or_fund_asks_too(): void
    {
        $this->dcar('2026-06-30');
        $this->deposit('2026-07-01', '02');

        $this->save(['or_date' => '2026-06-30'])->assertSessionHasErrors(['reported' => 'DCAR for Jun 30, 2026']);
        $this->save(['fund_no' => '02'])->assertSessionHasErrors(['reported' => 'Deposit of Fund 02 collections for Jul 1, 2026']);
    }

    public function test_an_ordinary_error_comes_before_the_warning(): void
    {
        $this->dcar('2026-07-01');

        $this->save(['or_no' => 'ABC'])->assertSessionHas('error')->assertSessionDoesntHaveErrors('reported');
    }

    public function test_cancelling_a_reported_receipt_is_shown_and_recorded(): void
    {
        $this->dcar('2026-07-01');
        $this->assertSame(['DCAR for Jul 1, 2026'], $this->get("/or/{$this->or->id}")->viewData('page')['props']['reported']);

        $this->post("/or/{$this->or->id}/cancel", ['reason' => 'Void'])->assertSessionHas('status');

        $entry = DB::table('audit_log')->sole();
        $this->assertSame(['Already reported.', ['DCAR for Jul 1, 2026']], [$entry->notes, json_decode($entry->new_value, true)['already_reported']]);
    }

    public function test_deleting_a_reported_receipt_is_recorded(): void
    {
        $this->dcar('2026-07-01');

        $this->delete("/or/{$this->or->id}", ['reason' => 'Not issued'])->assertSessionHas('status');

        $entry = DB::table('audit_log')->sole();
        $this->assertSame(['Already reported.', ['DCAR for Jul 1, 2026']], [$entry->notes, json_decode($entry->new_value, true)['already_reported']]);
    }
}
