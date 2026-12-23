<?php

namespace Tests\Feature;

use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A range is a counted set of forms, and which one is in use is a person's choice, on record. */
class OrRangeControlTest extends TestCase
{
    use RefreshDatabase;

    private int $office;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('funds')->insert(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        $this->office = self::homeOffice();
        $this->actingAs(User::factory()->create(['username' => 'ana']));
    }

    private function range(string $start, string $end, bool $active = false, array $over = []): int
    {
        return DB::table('or_number_ranges')->insertGetId($over + ['range_start' => $start, 'range_end' => $end, 'current_no' => $start, 'is_active' => $active, 'created_by' => 'T', 'office_id' => $this->office]);
    }

    private function receipts(string ...$numbers): void
    {
        foreach ($numbers as $no) {
            OrHeader::forceCreate(['or_no' => $no, 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T', 'office_id' => $this->office]);
        }
    }

    private function activeId(): ?int
    {
        return DB::table('or_number_ranges')->where('is_active', 1)->value('id');
    }

    private function activate(int $id, ?int $seen, array $over = [])
    {
        return $this->post("/maintenance/or-ranges/{$id}/activate", $over + ['active_id' => $seen]);
    }

    /** @return array<string, array{?string}> */
    public static function noEnd(): array
    {
        return ['blank' => [''], 'missing' => [null], 'spaces' => ['  ']];
    }

    #[DataProvider('noEnd')]
    public function test_a_range_must_have_an_ending_number(?string $end): void
    {
        $this->post('/maintenance/or-ranges', ['range_start' => '0001', 'range_end' => $end])->assertSessionHasErrors('range_end');
        $this->assertSame(0, DB::table('or_number_ranges')->count());
    }

    public function test_an_ending_number_of_zero_is_a_number_not_a_blank(): void
    {
        $this->post('/maintenance/or-ranges', ['range_start' => '5', 'range_end' => '0'])->assertSessionHasErrors('range_end');
    }

    /** @return array<string, array{?string, ?string}> */
    public static function badRows(): array
    {
        return ['no end' => ['0001', null], 'a blank end' => ['0001', ''], 'an end before the start' => ['1000', '999'], 'letters' => ['A1', 'A9']];
    }

    #[DataProvider('badRows')]
    public function test_the_database_refuses_a_range_without_a_proper_end(?string $start, ?string $end): void
    {
        $this->expectException(QueryException::class);
        DB::table('or_number_ranges')->insert(['range_start' => $start, 'range_end' => $end, 'current_no' => $start, 'created_by' => 'T', 'office_id' => $this->office]);
    }

    public function test_adding_a_range_leaves_the_active_one_and_its_next_number_alone(): void
    {
        $active = $this->range('0001', '0099', true, ['current_no' => '0007']);

        $this->post('/maintenance/or-ranges', ['range_start' => '0100', 'range_end' => '0199'])->assertSessionHas('status', fn ($m) => str_contains($m, 'not active'));

        $this->assertSame($active, $this->activeId());
        $this->assertDatabaseHas('or_number_ranges', ['id' => $active, 'current_no' => '0007']);
        $this->assertDatabaseHas('or_number_ranges', ['range_start' => '0100', 'is_active' => 0]);
        $this->assertDatabaseHas('audit_log', ['event_type' => 'record_add', 'table_name' => 'or_number_ranges', 'username' => 'ana', 'office_id' => $this->office]);
    }

    public function test_the_first_range_of_an_office_also_waits_to_be_activated(): void
    {
        $this->post('/maintenance/or-ranges', ['range_start' => '0001', 'range_end' => '0099'])->assertSessionHas('status');
        $this->assertNull($this->activeId());

        $this->activate(DB::table('or_number_ranges')->value('id'), null)->assertSessionHas('status', fn ($m) => str_contains($m, 'Next OR: 0001'));
        $this->assertNotNull($this->activeId());
    }

    public function test_leaving_a_range_that_still_has_numbers_needs_a_reason_which_is_kept(): void
    {
        $this->receipts('0001');
        $old = $this->range('0001', '0010', true);
        $new = $this->range('0100', '0199');

        $this->activate($new, $old)->assertSessionHasErrors('reason');
        $this->assertSame($old, $this->activeId());

        $this->activate($new, $old, ['reason' => 'Booklet returned to MSD'])->assertSessionHas('status');
        $this->assertSame($new, $this->activeId());
        $entry = DB::table('audit_log')->where('event_type', 'record_edit')->sole();
        $this->assertSame(['active_range' => '0001–0010', 'next_or' => '0001', 'remaining' => 9], json_decode($entry->old_value, true));
        $this->assertSame('Booklet returned to MSD', json_decode($entry->new_value, true)['reason']);
        $this->assertSame('ana', $entry->username);
    }

    public function test_no_reason_is_needed_when_the_current_range_is_used_up(): void
    {
        $this->receipts('0001', '0002');
        $old = $this->range('0001', '0002', true); // its saved flag does not say so yet
        $new = $this->range('0100', '0199');

        $this->activate($new, $old)->assertSessionHas('status');
        $this->assertSame($new, $this->activeId());
    }

    public function test_a_full_range_is_refused_whatever_its_flag_says_and_the_current_one_stays(): void
    {
        $this->receipts('0100', '0101');
        $old = $this->range('0001', '0010', true);
        $full = $this->range('0100', '0101'); // filled by an import: not marked used up

        $this->activate($full, $old, ['reason' => 'x'])->assertSessionHas('error', fn ($m) => str_contains($m, 'used up'));

        $this->assertSame($old, $this->activeId());
        $refusal = DB::table('audit_log')->where('event_type', 'or_range_refused')->sole();
        $this->assertSame(['0100', 'ana', $this->office], [$refusal->record_key, $refusal->username, $refusal->office_id]);
    }

    public function test_a_range_whose_number_was_freed_can_be_used_again(): void
    {
        $this->receipts('0100');
        $old = $this->range('0001', '0002', true);
        $freed = $this->range('0100', '0101', false, ['is_exhausted' => 1, 'current_no' => '0101']);

        $this->activate($freed, $old, ['reason' => 'x'])->assertSessionHas('status', fn ($m) => str_contains($m, 'Next OR: 0101'));
    }

    public function test_a_choice_made_from_an_old_screen_is_refused(): void
    {
        $first = $this->range('0001', '0010');
        $second = $this->range('0100', '0199', true); // someone activated it since the page was opened
        $third = $this->range('0200', '0299');

        $this->activate($third, $first, ['reason' => 'x'])->assertSessionHas('error', fn ($m) => str_contains($m, '0100–0199'));
        $this->post("/maintenance/or-ranges/{$third}/activate", ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame($second, $this->activeId());
    }

    public function test_another_offices_range_is_refused_and_unchanged(): void
    {
        $samar = DB::table('offices')->insertGetId(['office_name' => 'Samar', 'imis_code' => 'SFO', 'office_address' => 'A', 'contact_details' => 'N/A']);
        $theirs = $this->range('0500', '0599', false, ['office_id' => $samar]);

        $this->activate($theirs, null)->assertSessionHas('error');
        $this->post("/maintenance/or-ranges/{$theirs}/recompute")->assertNotFound();
        $this->delete("/maintenance/or-ranges/{$theirs}")->assertNotFound();
        $this->assertDatabaseHas('or_number_ranges', ['id' => $theirs, 'is_active' => 0]);
        $this->assertSame(1, DB::table('audit_log')->where('event_type', 'or_range_refused')->count());
    }

    public function test_a_used_up_range_does_not_hand_over_to_a_waiting_one(): void
    {
        $this->receipts('0001', '0002');
        $old = $this->range('0001', '0002', true);
        $this->range('0100', '0199');

        $this->get('/or/create')->assertInertia(fn ($p) => $p->where('issue.next', null));
        $this->assertSame($old, $this->activeId());
    }

    public function test_the_page_shows_how_many_numbers_each_range_has_left(): void
    {
        $this->receipts('0001', '0002', '0150');
        DB::table('or_headers')->where('or_no', '0002')->update(['is_deleted' => 1]); // still holds its number
        $this->range('0001', '0010', true);
        $this->range('0100', '0199');
        DB::table('recycled_or_numbers')->insert([['or_no' => '0001', 'office_id' => $this->office, 'recycled_by' => 'T'], ['or_no' => '0005', 'office_id' => $this->office, 'recycled_by' => 'T']]);

        $this->get('/maintenance/or-ranges')->assertInertia(fn ($p) => $p
            ->where('ranges.1.quantity', 10)->where('ranges.1.remaining', 8)
            ->where('ranges.0.quantity', 100)->where('ranges.0.remaining', 99)
            ->where('recycled.in_active', 1)); // 0001 is on a receipt again
    }

    public function test_a_recompute_is_on_record(): void
    {
        $this->receipts('0001');
        $id = $this->range('0001', '0002', true);

        $this->post("/maintenance/or-ranges/{$id}/recompute")->assertSessionHas('status');
        $entry = DB::table('audit_log')->where('table_name', 'or_number_ranges')->sole();
        $this->assertSame([['next_or' => '0001', 'used_up' => false], ['next_or' => '0002', 'used_up' => false]], [json_decode($entry->old_value, true), json_decode($entry->new_value, true)]);
    }
}
