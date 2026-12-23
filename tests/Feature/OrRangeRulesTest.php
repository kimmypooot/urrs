<?php

namespace Tests\Feature;

use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** An OR number belongs to one office's booklet: no range may take, or let go of, numbers that are on receipts. */
class OrRangeRulesTest extends TestCase
{
    use RefreshDatabase;

    private int $leyte;

    private int $samar;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('funds')->insert(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        $this->leyte = $this->office('Leyte', 'LFO');
        $this->samar = $this->office('Samar', 'SFO');
        $this->ana = User::factory()->create(['office_id' => $this->leyte]);
        $this->actingAs($this->ana);
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function range(string $start, ?string $end, bool $active = false): int
    {
        return DB::table('or_number_ranges')->insertGetId(['range_start' => $start, 'range_end' => $end, 'current_no' => $start, 'is_active' => $active, 'created_by' => 'T', 'office_id' => $this->leyte]);
    }

    private function receipt(string $no, int $office, array $over = []): void
    {
        OrHeader::forceCreate($over + ['or_no' => $no, 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T', 'office_id' => $office]);
    }

    private function add(string $start, ?string $end)
    {
        return $this->post('/maintenance/or-ranges', ['range_start' => $start, 'range_end' => $end]);
    }

    /** @return array<string, array{string, ?string, string}> */
    public static function badRanges(): array
    {
        return [
            'letters in the start' => ['A001', '0099', 'range_start'],
            'letters in the end' => ['0001', '00B9', 'range_end'],
            'a sign or point' => ['-1', '1.5', 'range_start'],
            'an end before the start' => ['0099', '0001', 'range_end'],
            'an end before the start that sorts after it as text' => ['1000', '999', 'range_end'],
        ];
    }

    #[DataProvider('badRanges')]
    public function test_a_range_needs_digits_and_an_end_not_before_its_start(string $start, ?string $end, string $field): void
    {
        $active = $this->range('5000', '5099', true);

        $this->add($start, $end)->assertSessionHasErrors($field);

        $this->assertSame([[$active, 1]], DB::table('or_number_ranges')->get()->map(fn ($r) => [$r->id, (int) $r->is_active])->all());
    }

    public function test_a_range_may_end_in_more_digits_or_have_no_end(): void
    {
        $this->add('999', '1000')->assertSessionHasNoErrors();
        $this->add('2000', null)->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('or_number_ranges')->count());
    }

    public function test_numbers_on_another_offices_receipts_cannot_be_registered(): void
    {
        $this->receipt('0050', $this->samar); // no range of Samar covers it: an import, or a range since deleted

        $this->add('0001', '0099')->assertSessionHasErrors('range_start');
        $error = session('errors')->first('range_start');
        $this->assertStringContainsString('Samar', $error);
        $this->assertStringContainsString('0050', $error);
        $this->assertSame(0, DB::table('or_number_ranges')->count());

        $this->add('0051', '0099')->assertSessionHasNoErrors();
    }

    public function test_the_offices_own_receipts_and_deleted_ones_do_not_stop_a_range(): void
    {
        $this->receipt('0001', $this->leyte);
        $this->receipt('0002', $this->samar, ['is_deleted' => 1]);

        $this->add('0001', '0099')->assertSessionHasNoErrors();
    }

    public function test_a_range_with_numbers_on_receipts_cannot_be_deleted(): void
    {
        $this->range('0100', '0199', true);
        $used = $this->range('0001', '0099');
        $this->receipt('0005', $this->leyte, ['is_cancelled' => 1]); // a cancelled receipt used its form too

        $this->delete("/maintenance/or-ranges/{$used}")->assertSessionHas('error', fn ($m) => str_contains($m, '1 receipt'));
        $this->assertDatabaseHas('or_number_ranges', ['id' => $used]);
        $this->assertDatabaseMissing('audit_log', ['event_type' => 'record_delete']);

        $unused = $this->range('0200', '0299');
        $this->delete("/maintenance/or-ranges/{$unused}")->assertSessionHas('status');
        $this->assertDatabaseMissing('or_number_ranges', ['id' => $unused]);
    }

    public function test_a_range_entered_twice_can_be_deleted_while_another_still_covers_its_receipts(): void
    {
        $this->range('0100', '0199', true);
        $this->range('0001', '0099');
        $inside = $this->range('0050', '0099');
        $this->receipt('0060', $this->leyte);

        $this->delete("/maintenance/or-ranges/{$inside}")->assertSessionHas('status');
        $this->assertDatabaseMissing('or_number_ranges', ['id' => $inside]);
    }

    public function test_another_offices_receipts_do_not_stop_a_deletion(): void
    {
        $this->range('0100', '0199', true);
        $mine = $this->range('0001', '0099');
        $this->receipt('0005', $this->samar);

        $this->delete("/maintenance/or-ranges/{$mine}")->assertSessionHas('status');
    }
}
