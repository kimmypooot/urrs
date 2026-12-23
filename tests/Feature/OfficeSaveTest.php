<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * What is saved belongs to one office: someone who may see every office never
 * changes the records of an office they did not choose.
 */
class OfficeSaveTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-07-01';

    private int $leyte;

    private int $samar;

    private User $admin;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        $this->leyte = $this->office('Leyte', 'LFO');
        $this->samar = $this->office('Samar', 'SFO');
        $this->admin = User::factory()->administrator()->create(['office_id' => $this->leyte, 'username' => 'admin']);
        $this->viewer = User::factory()->create(['role' => UserRole::RegionalViewer]);
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function receipt(int $office, string $orNo, float $total): void
    {
        OrHeader::forceCreate([
            'office_id' => $office, 'or_no' => $orNo, 'or_date' => self::DAY, 'or_date_original' => self::DAY, 'payor' => 'P', 'fund_no' => '01', 'fund_desc' => 'X',
            'total' => $total, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
    }

    /** Both offices have a balanced DCAR for the day: Leyte 100, Samar 200. */
    private function savedDcars(): void
    {
        foreach ([[$this->leyte, '0001', 1], [$this->samar, '0002', 2]] as [$office, $orNo, $hundreds]) {
            $this->receipt($office, $orNo, $hundreds * 100);
            $this->actingAs(User::factory()->create(['office_id' => $office]))->post('/reports/dcar', $this->hundreds($hundreds));
        }
    }

    private function hundreds(int $hundreds): array
    {
        return ['date' => self::DAY, 'counts' => ['01' => ['qty_100' => $hundreds]]];
    }

    /** @return array<int, float> counted per office */
    private function counted(): array
    {
        return DB::table('dcar_fund_counts')->orderBy('office_id')->pluck('total_counted', 'office_id')->map(fn ($v) => (float) $v)->all();
    }

    private function remarks(): array
    {
        return DB::table('collection_remarks')->orderBy('office_id')->pluck('remarks', 'office_id')->all();
    }

    public function test_a_regional_viewer_reads_the_dcar_and_raaf_but_cannot_save_them(): void
    {
        $this->savedDcars();
        $this->actingAs($this->viewer);

        $this->get('/reports/dcar?date='.self::DAY)->assertOk();
        $this->get('/reports/raaf')->assertOk();
        $this->post('/reports/dcar', $this->hundreds(0))->assertForbidden();
        $this->post('/reports/raaf', ['date_from' => self::DAY, 'date_to' => self::DAY, 'remarks' => 'X'])->assertForbidden();

        $this->assertSame([$this->leyte => 100.0, $this->samar => 200.0], $this->counted());
        $this->assertDatabaseCount('raaf_reports', 0);
    }

    public function test_nothing_is_saved_while_all_offices_are_shown(): void
    {
        $this->savedDcars();
        $this->actingAs($this->admin);

        $this->post('/reports/dcar', $this->hundreds(0))->assertSessionHasErrors('office_id')->assertSessionHas('error');
        $this->post('/reports/raaf', ['date_from' => self::DAY, 'date_to' => self::DAY])->assertSessionHasErrors('office_id');
        $this->post('/deposits', $this->deposit())->assertSessionHasErrors('office_id');
        $this->post('/deposits/remarks', $this->remark('X'))->assertSessionHasErrors('office_id');
        $this->post('/sync/import', ['csv_file' => $this->syncFile()])->assertSessionHasErrors('office_id');

        $this->assertSame([$this->leyte => 100.0, $this->samar => 200.0], $this->counted());
        foreach (['raaf_reports', 'collection_deposits', 'collection_remarks'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('or_headers', 2);
    }

    public function test_an_administrator_saves_a_dcar_for_the_chosen_office_only(): void
    {
        $this->savedDcars();
        $this->actingAs($this->admin)->post('/office-view', ['office_id' => $this->samar]);

        $this->post('/reports/dcar', $this->hundreds(1))->assertSessionHasNoErrors();

        $this->assertSame([$this->leyte => 100.0, $this->samar => 100.0], $this->counted());
        // Compared with Samar's own receipts (200), not every office's (300).
        $this->assertDatabaseHas('dcar_reports', ['office_id' => $this->samar, 'grand_recorded' => 200, 'grand_status' => 'SHORT', 'updated_by' => 'admin']);
        $this->assertDatabaseHas('dcar_reports', ['office_id' => $this->leyte, 'grand_status' => 'BALANCED', 'updated_by' => null]);
        $this->assertStringEndsWith('(for Samar)', DB::table('audit_log')->where('event_type', 'dcar_updated')->value('notes'));
    }

    public function test_the_office_the_page_showed_wins_over_one_picked_later_in_another_tab(): void
    {
        $this->savedDcars();
        $this->actingAs($this->admin)->post('/office-view', ['office_id' => $this->samar]);

        $this->post('/reports/dcar', $this->hundreds(5) + ['office_id' => $this->leyte])->assertSessionHasNoErrors();
        $this->assertSame([$this->leyte => 500.0, $this->samar => 200.0], $this->counted());

        // The page showed every office, whatever was picked since.
        $this->post('/reports/dcar', $this->hundreds(0) + ['office_id' => null])->assertSessionHasErrors('office_id');
        $this->assertSame([$this->leyte => 500.0, $this->samar => 200.0], $this->counted());
    }

    public function test_an_officer_always_saves_for_their_own_office(): void
    {
        $this->savedDcars();

        $this->actingAs(User::factory()->create(['office_id' => $this->leyte]))
            ->post('/reports/dcar', $this->hundreds(5) + ['office_id' => $this->samar])->assertSessionHasNoErrors();

        $this->assertSame([$this->leyte => 500.0, $this->samar => 200.0], $this->counted());
    }

    public function test_an_office_that_does_not_exist_is_refused(): void
    {
        DB::table('offices')->where('id', $this->samar)->update(['is_deleted' => 1]);

        foreach ([$this->samar, 999999] as $office) {
            $this->actingAs($this->admin)->post('/deposits/remarks', $this->remark('X') + ['office_id' => $office])->assertSessionHasErrors('office_id');
        }
        $this->assertDatabaseCount('collection_remarks', 0);
    }

    public function test_an_administrators_remark_deposit_and_raaf_go_to_the_chosen_office(): void
    {
        foreach ([$this->leyte, $this->samar] as $office) {
            $this->actingAs(User::factory()->create(['office_id' => $office]))->post('/deposits/remarks', $this->remark("office {$office}"));
        }
        $this->actingAs($this->admin)->post('/office-view', ['office_id' => $this->samar]);

        $this->post('/deposits/remarks', $this->remark('changed'))->assertSessionHasNoErrors();
        $this->post('/deposits', $this->deposit())->assertSessionHasNoErrors();
        $this->post('/reports/raaf', ['date_from' => self::DAY, 'date_to' => self::DAY, 'remarks' => 'R'])->assertSessionHasNoErrors();

        $this->assertSame([$this->leyte => "office {$this->leyte}", $this->samar => 'changed'], $this->remarks());
        $this->assertSame([$this->samar], DB::table('collection_deposits')->pluck('office_id')->all());
        $this->assertSame([$this->samar], DB::table('raaf_reports')->pluck('office_id')->all());
    }

    public function test_changing_a_deposit_compares_it_with_its_own_offices_collections(): void
    {
        $this->receipt($this->leyte, '0001', 1000);
        $this->receipt($this->samar, '0002', 100);
        $id = DB::table('collection_deposits')->insertGetId(['collection_date' => self::DAY, 'fund_no' => '01', 'deposit_date' => self::DAY, 'mode_code' => 'CASH', 'amount' => 100, 'created_by' => 'T', 'office_id' => $this->samar]);

        // Over Samar's 100, although under the 1,100 of both offices together.
        $this->actingAs($this->admin)->put("/deposits/{$id}", ['amount' => 150] + $this->deposit())->assertSessionHasNoErrors();

        $this->assertStringContainsString('exceed total collections (100.00)', session('status'));
        $this->assertDatabaseHas('collection_deposits', ['id' => $id, 'office_id' => $this->samar, 'amount' => 150]);
    }

    public function test_a_sync_file_is_compared_with_the_chosen_office_only(): void
    {
        $this->receipt($this->samar, '0050', 10);

        $this->actingAs($this->admin)->post('/sync/import', ['csv_file' => $this->syncFile(), 'office_id' => $this->leyte])->assertSessionHasNoErrors();

        $this->assertSame([$this->leyte, $this->samar], DB::table('or_headers')->where('or_no', '0050')->orderBy('office_id')->pluck('office_id')->all());
        $this->assertSame([$this->leyte], DB::table('or_items')->pluck('office_id')->all());
    }

    private function deposit(): array
    {
        return ['collection_date' => self::DAY, 'fund_no' => '01', 'deposit_date' => self::DAY, 'mode_code' => 'CASH', 'amount' => 5];
    }

    private function remark(string $text): array
    {
        return ['collection_date' => self::DAY, 'fund_no' => '01', 'remarks' => $text];
    }

    private function syncFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sync.csv', implode("\n", [
            '##SECTION,or_headers,v1', 'or_no,or_date,payor,fund_no,total,trans_type,col_off,created_by', '0050,'.self::DAY.',P,01,10,1,C,T',
            '##SECTION,or_items,v1', 'or_no,or_date,fund_no,code,nature,amount', '0050,'.self::DAY.',01,100,N,10', '',
        ]));
    }
}
