<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\OrPayee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'TRUST', 'fund_acct' => 'A']);
        Fund::forceCreate(['fund_no' => '03', 'fund_desc' => 'TRAINING', 'fund_acct' => 'B']);
    }

    /** @param array<string, mixed> $attributes */
    private function receipt(string $orNo, string $date, array $attributes = []): OrHeader
    {
        return OrHeader::forceCreate([
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'DOE, JANE',
            'fund_no' => '03', 'fund_desc' => 'TRAINING', 'total' => 500, 'trans_type' => 1,
            'col_off' => 'X', 'created_by' => 'T', ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function list(string $query = ''): array
    {
        return $this->actingAs(User::factory()->create())->get('/or'.$query)->viewData('page')['props'];
    }

    public function test_it_lists_newest_first_and_leaves_out_deleted_receipts(): void
    {
        $this->receipt('0001', '2026-01-05');
        $this->receipt('0003', '2026-03-01');
        $this->receipt('0002', '2026-03-01');
        $this->receipt('0099', '2026-04-01', ['is_deleted' => 1]);

        $props = $this->list();

        $this->assertSame(['0003', '0002', '0001'], collect($props['receipts']['data'])->pluck('or_no')->all());
        $this->assertSame(3, $props['receipts']['total']);
    }

    public function test_search_finds_a_payor_a_participant_and_a_fee_description_but_not_a_deleted_line(): void
    {
        $byPayor = $this->receipt('0001', '2026-01-01', ['payor' => 'ZAMORA, LUIS']);
        $byPayee = $this->receipt('0002', '2026-01-02');
        $byFee = $this->receipt('0003', '2026-01-03');
        $deletedLine = $this->receipt('0004', '2026-01-04');

        OrPayee::forceCreate(['header_id' => $byPayee->id, 'seq' => 1, 'payee_name' => 'ZAMORA, ANA']);
        foreach ([[$byFee, 0], [$deletedLine, 1]] as [$or, $deleted]) {
            OrItem::forceCreate(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $or->or_no, 'or_date' => '2026-01-01', 'fund_no' => '03', 'fund_desc' => 'T', 'code' => 'c', 'nature' => 'n', 'descript' => 'Zamora seminar', 'amount' => 1, 'is_deleted' => $deleted]);
        }

        $found = collect($this->list('?search=zamora')['receipts']['data'])->pluck('or_no')->sort()->values()->all();

        $this->assertSame(['0001', '0002', '0003'], $found);
    }

    public function test_it_filters_by_fund_and_date_range_and_shows_fee_descriptions_once(): void
    {
        $in = $this->receipt('0001', '2026-04-06', ['fund_no' => '02']);
        $this->receipt('0002', '2026-04-06', ['fund_no' => '03']);
        $this->receipt('0003', '2026-05-01', ['fund_no' => '02']);

        foreach ([1, 2] as $line) {
            OrItem::forceCreate(['office_id' => self::homeOffice(), 'header_id' => $in->id, 'or_no' => '0001', 'or_date' => '2026-04-06', 'fund_no' => '02', 'fund_desc' => 'T', 'code' => 'c'.$line, 'nature' => 'n', 'descript' => "Evaluation\nfee", 'amount' => 1]);
        }

        $data = $this->list('?fund_no=02&date_from=2026-04-01&date_to=2026-04-30')['receipts']['data'];

        $this->assertCount(1, $data);
        $this->assertSame('0001', $data[0]['or_no']);
        $this->assertSame(['Evaluation fee'], $data[0]['descriptions']);
    }

    public function test_a_cancelled_receipt_still_shows_marked_and_a_bad_filter_is_refused(): void
    {
        $this->receipt('0001', '2026-01-01', ['is_cancelled' => 1]);

        $this->assertTrue($this->list()['receipts']['data'][0]['cancelled']);
        $this->actingAs(User::factory()->create())->get('/or?per_page=7')->assertSessionHasErrors('per_page');
    }

    public function test_it_renders_the_inertia_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/or')
            ->assertInertia(fn (Assert $page) => $page->component('Or/Index')->has('funds', 2)->has('receipts.data'));
    }
}
