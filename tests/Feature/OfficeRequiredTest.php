<?php

namespace Tests\Feature;

use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Every receipt and OR number range belongs to an office: someone with none must choose one before saving. */
class OfficeRequiredTest extends TestCase
{
    use RefreshDatabase;

    private int $leyte;

    private int $samar;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('funds')->insert(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => '100', 'nature' => 'GENERAL FEE']);
        $this->leyte = $this->office('Leyte', 'LFO');
        $this->samar = $this->office('Samar', 'SFO');
        $this->admin = User::factory()->administrator()->create(['office_id' => null]);
        $this->actingAs($this->admin);
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function range(int $office, string $start = '0001', string $end = '0099', bool $active = true): int
    {
        return DB::table('or_number_ranges')->insertGetId(['range_start' => $start, 'range_end' => $end, 'current_no' => $start, 'is_active' => $active, 'created_by' => 'T', 'office_id' => $office]);
    }

    private function issue(array $over = [])
    {
        return $this->post('/or', $over + [
            'or_no' => '', 'or_date' => now()->toDateString(), 'fund_no' => '01', 'payor' => 'doe, jane', 'col_off' => 'rey uy', 'trans_type' => 1,
            'items' => [['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => 'GENERAL FEE', 'amount' => 150, 'origin' => 'user', 'qty' => 1]], 'payees' => [],
        ]);
    }

    public function test_an_administrator_with_no_office_must_choose_one_to_issue(): void
    {
        $this->range($this->leyte);
        $this->get('/or/create')->assertInertia(fn ($p) => $p->where('issue.blocked', fn ($m) => str_contains($m, 'Choose the office'))->where('issue.next', null));

        $this->issue()->assertSessionHas('error', fn ($m) => str_contains($m, 'Choose the office'));
        $this->assertSame(0, OrHeader::count());

        $this->get('/or/create?office_id='.$this->leyte)->assertInertia(fn ($p) => $p->where('issue.blocked', null)->where('issue.next.or_no', '0001'));
        $this->issue(['office_id' => $this->leyte])->assertSessionHas('status');
        $this->assertSame($this->leyte, OrHeader::sole()->office_id);
    }

    public function test_an_administrator_with_no_office_must_choose_one_to_add_a_range(): void
    {
        $new = ['range_start' => '0100', 'range_end' => '0199'];
        $this->get('/maintenance/or-ranges')->assertInertia(fn ($p) => $p->where('office', null)->where('ranges', []));
        $this->post('/maintenance/or-ranges', $new)->assertSessionHas('error');
        $this->post('/maintenance/or-ranges', $new + ['office_id' => 999])->assertSessionHas('error');
        $this->assertSame(0, DB::table('or_number_ranges')->count());

        $this->post('/maintenance/or-ranges', $new + ['office_id' => $this->samar])->assertSessionHas('status');
        $this->assertDatabaseHas('or_number_ranges', ['range_start' => '0100', 'office_id' => $this->samar]);
        $this->assertDatabaseHas('audit_log', ['table_name' => 'or_number_ranges', 'office_id' => $this->samar]);
    }

    public function test_the_ranges_page_shows_and_changes_the_office_picked_in_the_header(): void
    {
        $samar = $this->range($this->samar);
        $spare = $this->range($this->samar, '0100', '0199', false);
        $leyte = $this->range($this->leyte, '0200', '0299');
        $this->withSession(['office_view' => $this->samar]);

        $this->get('/maintenance/or-ranges')->assertInertia(fn ($p) => $p->where('office.name', 'Samar')->has('ranges', 2));
        $this->post("/maintenance/or-ranges/{$spare}/activate", ['active_id' => $samar, 'reason' => 'x'])->assertSessionHas('status');
        $this->assertSame([$spare, $leyte], DB::table('or_number_ranges')->where('is_active', 1)->orderBy('id')->pluck('id')->all());

        // The office the page showed wins over one picked later in another tab.
        $this->withSession(['office_view' => $this->leyte])->post("/maintenance/or-ranges/{$samar}/activate", ['office_id' => $this->samar, 'active_id' => $spare, 'reason' => 'x'])->assertSessionHas('status');
        $this->assertSame([$samar, $leyte], DB::table('or_number_ranges')->where('is_active', 1)->orderBy('id')->pluck('id')->all());
    }

    public function test_an_officer_cannot_choose_another_office_for_a_range(): void
    {
        $this->actingAs(User::factory()->create(['office_id' => $this->leyte]));

        $this->post('/maintenance/or-ranges', ['range_start' => '0100', 'range_end' => '0199', 'office_id' => $this->samar])->assertSessionHas('status');
        $this->assertSame($this->leyte, DB::table('or_number_ranges')->value('office_id'));
    }

    public function test_someone_not_placed_in_an_office_saves_nothing(): void
    {
        $this->actingAs(User::factory()->create(['office_id' => null]));

        $zip = UploadedFile::fake()->createWithContent('x.zip', 'x');
        foreach (['/sync/import' => [], '/maintenance/or-ranges' => ['range_start' => '0100', 'range_end' => '0199'], '/maintenance/legacy-import/upload' => ['source' => $zip]] as $url => $data) {
            $this->post($url, $data)
                ->assertSessionHas('error', fn ($m) => str_contains($m, 'not placed in an office'));
        }
        $this->assertSame([0, 0], [DB::table('or_number_ranges')->count(), DB::table('legacy_import_batches')->count()]);
    }

    public function test_a_legacy_import_is_uploaded_for_the_office_picked_and_handled_as_that_office(): void
    {
        $upload = fn () => $this->post('/maintenance/legacy-import/upload', ['source' => UploadedFile::fake()->createWithContent('x.zip', 'not a zip')]);
        $upload()->assertSessionHas('error', fn ($m) => str_contains($m, 'Choose one office'));
        $this->assertSame(0, DB::table('legacy_import_batches')->count());

        // An administrator of one office working on another's batch: what it saves is the batch's office's.
        $this->actingAs(User::factory()->administrator()->create(['office_id' => $this->leyte]));
        $id = DB::table('legacy_import_batches')->insertGetId(['batch_code' => 'LIM-20260101-0001', 'source_name' => 'x', 'source_sha256' => str_repeat('a', 64), 'source_size' => 1, 'created_by' => 'T', 'office_id' => $this->samar]);
        $this->post("/maintenance/legacy-import/{$id}/cancel")->assertRedirect();
        $this->assertSame($this->samar, request()->attributes->get('acting_office'));
    }

    public function test_the_database_refuses_a_receipt_or_range_with_no_office(): void
    {
        foreach ([
            'or_number_ranges' => ['range_start' => '1', 'range_end' => '2', 'current_no' => '1', 'created_by' => 'T'],
            'recycled_or_numbers' => ['or_no' => '1', 'recycled_by' => 'T'],
            'or_headers' => ['or_no' => '1', 'or_date' => '2026-01-02', 'or_date_original' => '2026-01-02', 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'G', 'total' => 1, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T'],
        ] as $table => $row) {
            try {
                DB::table($table)->insert($row + ['office_id' => null]);
                $this->fail("{$table} accepted a row with no office.");
            } catch (QueryException $e) {
                $this->assertStringContainsString("'office_id' cannot be null", $e->getMessage());
            }
        }
        $this->assertFalse(collect(Schema::getColumns('or_items'))->firstWhere('name', 'office_id')['nullable']);
    }
}
