<?php

namespace Tests\Feature;

use App\Models\OrHeader;
use App\Models\User;
use App\Services\Lx300Printer;
use App\Services\OrInventory;
use App\Services\OrLowAlert;
use App\Support\Legacy\LegacyCutoff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Each office has its own printer, cutoff date, low-number alert and print confirmation. */
class OfficeSettingsTest extends TestCase
{
    use RefreshDatabase;

    private int $leyte;

    private int $samar;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('funds')->updateOrInsert(['fund_no' => '01'], ['fund_desc' => 'GENERAL FUND', 'fund_acct' => 'A']);
        $this->leyte = $this->office('Leyte', 'LFO');
        $this->samar = $this->office('Samar', 'SFO');
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function admin(?int $office): User
    {
        return User::factory()->administrator()->create(['office_id' => $office]);
    }

    private function shared(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => $key], ['setting_value' => $value]);
    }

    /** @return array<string, mixed> */
    private function form(int $office, array $over = []): array
    {
        return $over + ['office_id' => $office, 'agency_name' => 'CSC', 'low_or_number_alert' => 10, 'low_or_alert_frequency' => 1, 'lx300_printer' => '', 'or_print_confirm' => true, 'legacy_cutoff_date' => ''];
    }

    private function receipt(int $office): OrHeader
    {
        return OrHeader::forceCreate(['or_no' => 'R'.$office, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'F', 'total' => 5, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T', 'office_id' => $office]);
    }

    public function test_two_offices_keep_different_settings(): void
    {
        $this->actingAs($this->admin($this->leyte));
        $this->put('/settings', $this->form($this->leyte, ['lx300_printer' => '\\\\leyte\\LX300', 'legacy_cutoff_date' => '2026-03-31', 'low_or_number_alert' => 25, 'low_or_alert_frequency' => 5, 'or_print_confirm' => false]))->assertSessionHasNoErrors();
        $this->put('/settings', $this->form($this->samar, ['lx300_printer' => '\\\\samar\\LX300', 'legacy_cutoff_date' => '2026-05-31']))->assertSessionHasNoErrors();

        $this->assertSame(['\\\\leyte\\LX300', '\\\\samar\\LX300'], [Lx300Printer::printerSetting($this->leyte), Lx300Printer::printerSetting($this->samar)]);

        $seen = [];
        foreach ([$this->leyte, $this->samar] as $office) {
            $this->refreshApplicationRequest();
            $this->actingAs($user = User::factory()->create(['office_id' => $office]));
            $id = DB::table('or_number_ranges')->insertGetId(['range_start' => "{$office}00", 'range_end' => "{$office}14", 'current_no' => "{$office}00", 'is_active' => 1, 'created_by' => 'T', 'office_id' => $office]);
            $inventory = OrInventory::snapshot();   // 15 left: low for Leyte (25), not for Samar (10)
            $seen[] = [LegacyCutoff::get(), $inventory['status'], OrLowAlert::state($user->username, $inventory)['frequency'], $this->getJson('/or/'.$this->receipt($office)->id.'/print-check')->json('confirm_before_print')];
        }
        $this->assertSame([['2026-03-31', 'low', 5, false], ['2026-05-31', 'ok', 1, true]], $seen);
    }

    /** Between two people in one test: what the scope kept for the first one's request. */
    private function refreshApplicationRequest(): void
    {
        $this->app->instance('request', request()->duplicate([], [], []));
    }

    public function test_the_values_set_before_stay_with_the_office_they_were_set_for(): void
    {
        $this->shared('active_office_id', (string) $this->leyte);
        foreach (['lx300_printer' => '\\\\old\\LX300', 'legacy_cutoff_date' => '2026-03-31', 'low_or_number_alert' => '33', 'or_print_confirm' => '0'] as $key => $value) {
            $this->shared($key, $value);
        }

        $page = fn (int $office) => $this->actingAs($this->admin($office))->get('/settings')->viewData('page')['props'];
        $this->assertSame(['agency_name' => '', 'low_or_number_alert' => 33, 'low_or_alert_frequency' => 1, 'lx300_printer' => '\\\\old\\LX300', 'or_print_confirm' => false, 'legacy_cutoff_date' => '2026-03-31'], $page($this->leyte)['values']);

        // Another office never prints to that printer or exports by that date; the harmless ones stay as they were.
        $this->refreshApplicationRequest();
        $samar = $page($this->samar);
        $this->assertSame('Samar', $samar['office']['name']);
        $this->assertSame(['', '', 33, false], [$samar['values']['lx300_printer'], $samar['values']['legacy_cutoff_date'], $samar['values']['low_or_number_alert'], $samar['values']['or_print_confirm']]);
        $this->assertNull(LegacyCutoff::get($this->samar));
        $this->assertSame('2026-03-31', LegacyCutoff::get($this->leyte));
    }

    public function test_saving_for_one_office_changes_no_other_and_is_audited_with_its_office(): void
    {
        $this->shared('active_office_id', (string) $this->leyte);
        $this->shared('legacy_cutoff_date', '2026-03-31');
        $this->actingAs($this->admin($this->leyte));

        $this->put('/settings', $this->form($this->samar, ['legacy_cutoff_date' => '2026-05-31', 'agency_name' => 'NEW NAME']));

        $this->assertSame(['2026-03-31', '2026-05-31'], [LegacyCutoff::get($this->leyte), LegacyCutoff::get($this->samar)]);
        $this->assertDatabaseHas('settings', ['setting_key' => 'agency_name', 'setting_value' => 'NEW NAME']);   // one name for the region
        $entry = DB::table('audit_log')->where('table_name', 'settings')->latest('id')->first();
        $this->assertSame($this->samar, (int) $entry->office_id);
        $this->assertStringContainsString('Samar', (string) $entry->notes);
    }

    public function test_someone_with_no_office_chosen_changes_only_the_agency_name(): void
    {
        $this->actingAs($this->admin(null));

        $this->get('/settings')->assertInertia(fn ($p) => $p->where('office', null));
        $this->put('/settings', ['agency_name' => 'CSC RO VIII', 'office_id' => null])->assertSessionHasNoErrors();

        $this->assertSame(['agency_name'], DB::table('settings')->whereIn('setting_value', ['CSC RO VIII'])->pluck('setting_key')->all());
        $this->assertSame(0, DB::table('settings')->where('setting_key', 'like', '%@%')->count());
    }

    public function test_a_receipt_prints_to_the_printer_of_the_office_that_issued_it(): void
    {
        $this->shared('active_office_id', (string) $this->leyte);
        $this->shared('lx300_printer', '\\\\old\\LX300');
        $or = $this->receipt($this->samar);
        $this->actingAs($this->admin($this->leyte));

        $url = $this->postJson("/or/{$or->id}/print-request", ['expected_or_no' => $or->or_no, 'request_uid' => str_repeat('a', 32), 'output' => 'escp'])->json('url');
        $this->get($url)->assertSessionHas('error', fn ($m) => str_contains($m, 'shared path'));   // Samar has none: nothing goes to Leyte's
    }

    public function test_another_offices_receipts_do_not_bring_the_low_number_alert_back(): void
    {
        $this->actingAs($user = User::factory()->create(['office_id' => $this->leyte]));
        $id = DB::table('or_number_ranges')->insertGetId(['range_start' => '100', 'range_end' => '105', 'current_no' => '100', 'is_active' => 1, 'created_by' => 'T', 'office_id' => $this->leyte]);
        OrLowAlert::acknowledge($user->username, $id, 0, 6);
        $issue = fn (int $office) => DB::table('audit_log')->insert(['event_type' => 'or_create', 'table_name' => 'or_headers', 'username' => 'x', 'office_id' => $office]);

        $issue($this->samar);
        $this->assertFalse(OrLowAlert::state($user->username, OrInventory::snapshot())['due']);
        $issue($this->leyte);
        $this->assertTrue(OrLowAlert::state($user->username, OrInventory::snapshot())['due']);
    }
}
