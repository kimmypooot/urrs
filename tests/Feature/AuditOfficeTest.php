<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Support\Legacy\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** OR numbers repeat between offices, so an audit entry says which office's record it is about. */
class AuditOfficeTest extends TestCase
{
    use RefreshDatabase;

    private int $leyte;

    private int $samar;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => '100', 'nature' => 'GENERAL FEE']);
        $this->leyte = $this->office('Leyte', 'LFO');
        $this->samar = $this->office('Samar', 'SFO');
        $this->admin = User::factory()->administrator()->create(['office_id' => $this->leyte]);
        $this->actingAs($this->admin);
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function receipt(int $office): OrHeader
    {
        $or = OrHeader::forceCreate([
            'office_id' => $office, 'or_no' => '0001', 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'P', 'fund_no' => '01', 'fund_desc' => 'X',
            'total' => 150, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        DB::table('or_items')->insert(['header_id' => $or->id, 'office_id' => $office, 'or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '01', 'fund_desc' => 'X', 'code' => '100', 'nature' => 'GENERAL FEE', 'amount' => 150]);

        return $or;
    }

    private function officeOf(string $event): ?int
    {
        return DB::table('audit_log')->where('event_type', $event)->sole()->office_id;
    }

    public function test_cancelling_another_offices_receipt_names_the_receipts_office(): void
    {
        $this->receipt($this->leyte);
        $or = $this->receipt($this->samar);

        $this->post("/or/{$or->id}/cancel", ['reason' => 'Void'])->assertSessionHas('status');

        $this->assertSame($this->samar, $this->officeOf('or_cancel'));
    }

    public function test_editing_another_offices_receipt_names_the_receipts_office(): void
    {
        $or = $this->receipt($this->samar);

        $this->put("/or/{$or->id}", [
            'or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '01', 'payor' => 'Q', 'col_off' => 'X', 'trans_type' => 1,
            'items' => [['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => '', 'amount' => 150, 'qty' => 1]], 'payees' => [],
        ])->assertSessionHas('status');

        $this->assertSame($this->samar, $this->officeOf('or_edit'));
    }

    public function test_deleting_another_offices_receipt_names_the_receipts_office(): void
    {
        $or = $this->receipt($this->samar);

        $this->delete("/or/{$or->id}", ['reason' => 'Not issued'])->assertSessionHas('status');

        $this->assertSame($this->samar, $this->officeOf('or_delete'));
    }

    public function test_an_export_names_the_office_exported_and_none_when_it_was_all_of_them(): void
    {
        $this->receipt($this->samar);

        $this->get('/sync/export')->assertOk();
        $this->assertNull($this->officeOf('sync_export'));

        DB::table('audit_log')->delete();
        $this->get('/sync/export?office_id='.$this->samar)->assertOk();
        $this->assertSame($this->samar, $this->officeOf('sync_export'));
    }

    public function test_what_an_office_owns_is_its_own_and_what_all_offices_share_is_nobodys(): void
    {
        AuditEntry::record('record_add', 'or_number_ranges', '0001', null, null, 'ann');
        AuditEntry::record('dcar_created', null, null, null, null, 'ann');
        AuditEntry::record('record_edit', 'funds', '01', null, null, 'ann');
        AuditEntry::record('login', null, null, null, null, 'ann');

        $this->assertSame([$this->leyte, $this->leyte, null, null], DB::table('audit_log')->orderBy('id')->pluck('office_id')->all());
    }

    public function test_a_legacy_import_entry_names_the_batchs_office(): void
    {
        DB::table('legacy_import_batches')->insert(['batch_code' => 'LI-1', 'source_name' => 'x', 'source_sha256' => str_repeat('a', 64), 'source_size' => 1, 'created_by' => 'T', 'office_id' => $this->samar]);

        (new AuditService)->log('legacy_import_cancel', 'legacy_import_batches', 'LI-1');

        $this->assertSame($this->samar, $this->officeOf('legacy_import_cancel'));
    }

    public function test_the_page_shows_the_office_and_filters_by_it(): void
    {
        AuditEntry::record('or_cancel', 'or_headers', '0001', null, null, 'ann', null, $this->samar);
        AuditEntry::record('or_cancel', 'or_headers', '0001', null, null, 'ann', null, $this->leyte);
        AuditEntry::record('record_edit', 'funds', '01', null, null, 'ann');
        $names = fn (string $q) => array_column(json_decode(json_encode($this->get('/audit'.$q)->assertOk()->viewData('page')['props']['logs']['data']), true), 'office_name');

        $this->assertSame([null, 'Leyte', 'Samar'], $names(''));
        $this->assertSame(['Samar'], $names('?office='.$this->samar));
    }

    public function test_entries_are_still_kept_and_shown_before_the_database_is_updated(): void
    {
        // The code is in place but its migration has not run, or a backup from an older version was restored.
        Schema::partialMock()->shouldReceive('hasColumn')->with('audit_log', 'office_id')->andReturnFalse();
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });

        AuditEntry::record('or_cancel', 'or_headers', '0001', null, null, 'ann', null, $this->samar);
        $this->get('/audit?office='.$this->samar)->assertOk();

        $this->assertDatabaseHas('audit_log', ['event_type' => 'or_cancel', 'username' => 'ann']);
        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'audit_log') && str_contains($sql, 'office_id'))));
    }
}
