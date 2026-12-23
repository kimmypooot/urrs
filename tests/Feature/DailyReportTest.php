<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'fund_acct' => 'A']);
        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'TRUST FUND', 'fund_acct' => 'B']);
        $this->user = User::factory()->create(['name' => 'Juan Amorden']);
    }

    private function deposit(array $over): void
    {
        DB::table('deposit_modes')->insertOrIgnore(['code' => 'cash', 'label' => 'Cash']);
        DB::table('collection_deposits')->insert($over + ['office_id' => self::homeOffice(), 'collection_date' => '2026-07-01', 'deposit_date' => '2026-07-02', 'mode_code' => 'cash', 'amount' => 1, 'created_by' => 'T']);
    }

    private function receipt(string $orNo, string $date, array $amounts, array $over = []): OrHeader
    {
        $or = OrHeader::forceCreate($over + [
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => $date, 'or_date_original' => $date, 'payor' => "PAYOR {$orNo}", 'fund_no' => '01', 'fund_desc' => 'GENERAL FUND',
            'total' => array_sum($amounts), 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        foreach ($amounts as $i => $amount) {
            OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => $date, 'fund_no' => '01', 'fund_desc' => 'G', 'code' => "c{$i}", 'nature' => "NATURE {$i}", 'descript' => $i === 0 ? null : "DESC {$i}", 'amount' => $amount, 'is_cancelled' => $over['is_cancelled'] ?? 0]);
        }

        return $or;
    }

    private function props(string $query = '')
    {
        return $this->actingAs($this->user)->get('/reports/daily'.$query)->assertOk()->viewData('page')['props'];
    }

    public function test_the_day_lists_its_receipts_with_lines_in_or_order_and_the_total(): void
    {
        $this->receipt('0002', '2026-07-01', [100, 50.25], ['trans_type' => 5, 'fund_no' => '02']);
        $this->receipt('0001', '2026-07-01', [200]);
        $this->receipt('0003', '2026-07-02', [999]); // another day

        $props = $this->props('?date=2026-07-01');

        $this->assertSame(['0001', '0002'], array_column($props['report']['receipts'], 'or_no'));
        $second = $props['report']['receipts'][1];
        $this->assertSame(['EFT', '02', false], [$second['payment'], $second['fund_no'], $second['cancelled']]);
        $this->assertSame([['nature' => 'NATURE 0', 'amount' => 100.0], ['nature' => 'DESC 1', 'amount' => 50.25]], $second['lines']);
        $this->assertSame(350.25, $props['report']['total']);
        $this->assertTrue($props['searched']);
        $this->assertSame('2026-07-01', $props['date']);
        $this->assertSame('Juan Amorden', $props['generated']['by']);
    }

    public function test_a_cancelled_receipt_is_listed_but_not_counted(): void
    {
        $this->receipt('0001', '2026-07-01', [100]);
        $this->receipt('0002', '2026-07-01', [400], ['is_cancelled' => 1]);

        $report = $this->props('?date=2026-07-01')['report'];

        $this->assertSame(['0001', '0002'], array_column($report['receipts'], 'or_no'));
        $this->assertTrue($report['receipts'][1]['cancelled']);
        $this->assertSame(100.0, $report['total']);
        $this->assertSame(1, $report['cancelled']);
    }

    public function test_a_deleted_receipt_is_not_shown(): void
    {
        $this->receipt('0001', '2026-07-01', [100]);
        $this->receipt('0002', '2026-07-01', [400], ['is_deleted' => 1]);

        $this->assertSame(['0001'], array_column($this->props('?date=2026-07-01')['report']['receipts'], 'or_no'));
    }

    public function test_remarks_and_deposit_notes_are_shown_even_on_a_day_with_no_receipts(): void
    {
        DB::table('collection_remarks')->insert(['office_id' => self::homeOffice(), 'collection_date' => '2026-07-01', 'fund_no' => '02', 'remarks' => 'Holiday: no collection.', 'created_by' => 'T']);
        DB::table('collection_remarks')->insert(['office_id' => self::homeOffice(), 'collection_date' => '2026-07-01', 'fund_no' => '01', 'remarks' => '', 'created_by' => 'T']); // empty: not shown
        $this->deposit(['fund_no' => '02', 'remarks' => 'Holiday: no collection.']);        // same as the remark: not repeated
        $this->deposit(['fund_no' => '02', 'remarks' => 'Deposited &amp; verified']);       // the old system stored it encoded
        $this->deposit(['fund_no' => '01', 'remarks' => 'Late deposit']);
        $this->deposit(['fund_no' => '01', 'remarks' => 'removed', 'is_deleted' => 1]);

        $report = $this->props('?date=2026-07-01')['report'];

        $this->assertSame([], $report['receipts']);
        $this->assertSame([
            ['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'remark' => '', 'deposit_notes' => ['Late deposit'], 'office' => ''],
            ['fund_no' => '02', 'fund_desc' => 'TRUST FUND', 'remark' => 'Holiday: no collection.', 'deposit_notes' => ['Deposited & verified'], 'office' => ''],
        ], $report['remarks']);
    }

    public function test_it_opens_on_today_and_refuses_a_bad_date(): void
    {
        $this->receipt('0001', now()->toDateString(), [10]);

        $props = $this->props();
        $this->assertSame([now()->toDateString(), false], [$props['date'], $props['searched']]);
        $this->assertCount(1, $props['report']['receipts']);

        $this->actingAs($this->user)->get('/reports/daily?date=yesterday')->assertSessionHasErrors('date');
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/reports/daily')->assertRedirect('/login');
    }
}
