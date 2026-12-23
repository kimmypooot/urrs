<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\OrInventory;
use App\Services\OrLowAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrAlertAndAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'G', 'fund_acct' => 'A']);
    }

    private function range(string $start, ?string $end, int $active = 1, ?string $current = null): int
    {
        return (int) DB::table('or_number_ranges')->insertGetId(['office_id' => self::homeOffice(), 'range_start' => $start, 'range_end' => $end ?? '', 'current_no' => $current ?? $start, 'is_active' => $active, 'received_date' => '2026-01-01', 'source' => 'T', 'created_by' => 'T']);
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => $key], ['setting_value' => $value]);
    }

    private function receipt(string $no): void
    {
        OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'G', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
    }

    public function test_the_status_follows_what_can_still_be_issued(): void
    {
        $this->assertSame(OrInventory::NONE, OrInventory::snapshot()['status']);

        $this->range('100', '120');
        $this->setting('low_or_number_alert', '10');
        $inv = OrInventory::snapshot();
        $this->assertSame([OrInventory::OK, 21], [$inv['status'], $inv['remaining']]);

        $this->setting('low_or_number_alert', '25');
        $this->assertSame(OrInventory::LOW, OrInventory::snapshot()['status']);

        // Numbers already on a receipt are not free, wherever they came from.
        $this->receipt('105');
        $this->assertSame(20, OrInventory::snapshot()['remaining']);

        // A recycled number inside the range outside the free span counts once more.
        DB::table('or_number_ranges')->update(['current_no' => '110']);
        DB::table('recycled_or_numbers')->insert(['office_id' => self::homeOffice(), 'or_no' => '102', 'recycled_by' => 'T']);
        $this->assertSame(11 + 1, OrInventory::snapshot()['remaining']);

        $this->setting('low_or_number_alert', 'abc');
        $this->assertFalse(OrInventory::snapshot()['threshold_valid']);
        $this->assertNotSame(OrInventory::LOW, OrInventory::snapshot()['status']);
    }

    public function test_an_open_ended_range_cannot_run_low_and_a_used_up_one_says_so(): void
    {
        $id = $this->range('100', null);
        $this->assertSame(OrInventory::UNLIMITED, OrInventory::snapshot()['status']);

        DB::table('or_number_ranges')->where('id', $id)->update(['range_end' => '101', 'is_exhausted' => 1]);
        $inv = OrInventory::snapshot();
        $this->assertSame(OrInventory::EXHAUSTED, $inv['status']);
        $this->assertSame('danger', OrInventory::message($inv)['level']);
    }

    public function test_the_popup_is_due_first_then_again_after_the_frequency_of_issued_receipts(): void
    {
        $id = $this->range('100', '105');
        $this->setting('low_or_number_alert', '10');
        $this->setting('low_or_alert_frequency', '2');
        $inv = OrInventory::snapshot();

        $ann = User::factory()->create()->username;
        $cy = User::factory()->create()->username;
        $this->assertTrue(OrLowAlert::state($ann, $inv)['due']);

        OrLowAlert::acknowledge($ann, $id, OrLowAlert::state($ann, $inv)['mark'], 6);
        $this->assertFalse(OrLowAlert::state($ann, $inv)['due']);

        AuditEntry::record('or_create', 'or_headers', '100', null, null, 'bob');
        $this->assertFalse(OrLowAlert::state($ann, $inv)['due']);
        AuditEntry::record('or_create', 'or_headers', '101', null, null, 'bob');
        $this->assertTrue(OrLowAlert::state($ann, $inv)['due']);
        $this->assertTrue(OrLowAlert::state($cy, $inv)['due']); // another user has not acknowledged

        $this->assertSame('stale', OrLowAlert::acknowledge($ann, $id + 99, 0, null));
    }

    public function test_the_acknowledgements_are_cleared_once_the_numbers_are_no_longer_low(): void
    {
        $id = $this->range('100', '105');
        $ann = User::factory()->create()->username;
        $this->setting('low_or_number_alert', '10');
        OrLowAlert::acknowledge($ann, $id, 0, 6);

        $this->setting('low_or_number_alert', '1');
        OrLowAlert::state($ann, OrInventory::snapshot());

        $this->assertDatabaseCount('or_low_alert_acks', 0);
        $this->assertSame(1, OrLowAlert::parseFrequency('0') ?: 1);
        $this->assertSame(7, OrLowAlert::parseFrequency('7'));
    }

    public function test_the_receipt_page_and_dashboard_carry_the_warning_and_the_ack_route_records_it(): void
    {
        $id = $this->range('100', '105');
        $this->setting('low_or_number_alert', '10');
        $user = User::factory()->create();
        $this->actingAs($user);

        $props = $this->get('/or/create')->viewData('page')['props']['issue'];
        $this->assertSame('low', $props['inventory']['status']);
        $this->assertTrue($props['lowAlert']['due']);
        $this->assertContains('Low Official Receipt Number Alert', array_column($this->get('/dashboard')->viewData('page')['props']['notices'], 'title'));

        $this->post('/or/low-alert', ['range_id' => $id, 'mark' => $props['lowAlert']['mark'], 'remaining' => 6])->assertRedirect();
        $this->assertDatabaseHas('or_low_alert_acks', ['username' => $user->username, 'range_id' => $id]);
        $this->assertFalse($this->get('/or/create')->viewData('page')['props']['issue']['lowAlert']['due']);
    }

    public function test_the_audit_log_is_for_administrators_and_filters_by_search_event_and_date(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/audit')->assertForbidden();

        $this->actingAs(User::factory()->administrator()->create());
        AuditEntry::record('or_create', 'or_headers', 'A1', null, ['x' => 1], 'ann', 'first');
        AuditEntry::record('settings_update', 'settings', 'k', null, null, 'bob', '50% off_x');
        DB::table('audit_log')->where('record_key', 'A1')->update(['created_at' => '2026-01-05 10:00:00']);

        $rows = fn (array $q) => $this->get('/audit?'.http_build_query($q))->assertOk()->viewData('page')['props']['logs']['data'];

        $this->assertCount(2, $rows([]));
        $this->assertCount(1, $rows(['event_type' => 'or_create']));
        $this->assertCount(1, $rows(['search' => 'ann']));
        $this->assertCount(1, $rows(['search' => '50%']));   // the % is text, not a wildcard
        $this->assertCount(0, $rows(['search' => '%zz%']));
        $this->assertCount(1, $rows(['from' => '2026-01-01', 'to' => '2026-01-31']));
        $this->assertSame('settings_update', $rows([])[0]->event_type ?? $rows([])[0]['event_type']);
        $this->assertContains('or_create', $this->get('/audit')->viewData('page')['props']['events']);
    }
}
