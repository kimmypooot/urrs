<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\OrPayee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '03', 'fund_desc' => 'TRAINING', 'fund_acct' => 'B']);
        DB::table('settings')->insert(['setting_key' => 'or_print_tracking_started', 'setting_value' => '2026-06-01 00:00:00']);
    }

    /** @param array<string, mixed> $attributes */
    private function receipt(array $attributes = []): OrHeader
    {
        return OrHeader::forceCreate([
            'office_id' => self::homeOffice(),
            'or_no' => '0001', 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'DOE, JANE',
            'fund_no' => '03', 'fund_desc' => 'TRAINING', 'total' => 1500, 'trans_type' => 1,
            'col_off' => 'X', 'created_by' => 'jtan', 'created_at' => '2026-07-01 09:00:00', ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function props(OrHeader $or): array
    {
        return $this->actingAs(User::factory()->create())->get("/or/{$or->id}")->assertOk()->viewData('page')['props'];
    }

    private function printRequest(OrHeader $or, string $status = 'initiated', ?int $headerId = -1): void
    {
        DB::table('or_print_requests')->insert([
            'request_uid' => md5(uniqid()), 'or_header_id' => $headerId === -1 ? $or->id : $headerId, 'or_no' => $or->or_no,
            'action' => 'print', 'output' => 'pdf', 'status' => $status, 'requested_by' => 'JTAN', 'requested_at' => '2026-07-02 10:00:00',
        ]);
    }

    public function test_it_shows_the_lines_the_participants_and_the_issuers_name(): void
    {
        $or = $this->receipt();
        OrItem::forceCreate(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '03', 'fund_desc' => 'T', 'code' => '622-01', 'nature' => 'SEMINAR', 'descript' => 'LACE', 'amount' => 1500]);
        OrPayee::forceCreate(['header_id' => $or->id, 'seq' => 2, 'payee_name' => 'SECOND']);
        OrPayee::forceCreate(['header_id' => $or->id, 'seq' => 1, 'payee_name' => 'FIRST']);
        OrPayee::forceCreate(['header_id' => $or->id, 'seq' => 3, 'payee_name' => '  ']);
        User::factory()->create(['username' => 'JTAN', 'name' => 'JASON TAN']);

        $data = $this->props($or)['or'];

        $this->assertSame('July 01, 2026', $data['or_date']);
        $this->assertSame('Jason Tan', $data['issued_by']);
        $this->assertSame(['FIRST', 'SECOND'], $data['payees']);
        $this->assertSame('622-01', $data['items'][0]['code']);
        $this->assertSame('Cash', $data['payment']);
    }

    public function test_an_issuer_who_is_not_in_imis_shows_as_the_stored_username(): void
    {
        $this->assertSame('jtan', $this->props($this->receipt())['or']['issued_by']);
    }

    public function test_each_payment_mode_lists_its_own_reference_lines(): void
    {
        $check = $this->receipt(['trans_type' => 2, 'chk_bank' => 'LANDBANK', 'chk_no' => '2049611', 'chk_date' => '2026-07-01']);

        $details = $this->props($check)['or']['payment_details'];

        $this->assertSame(['Drawee Bank', 'Check No.', 'Check Date'], array_column($details, 'label'));
        $this->assertSame('07/01/2026', $details[2]['value']);
        $this->assertSame([], $this->props($this->receipt(['or_no' => '0002']))['or']['payment_details']);
    }

    public function test_cancelled_deleted_and_imported_receipts_say_so(): void
    {
        $cancelled = $this->receipt(['is_cancelled' => 1, 'cancelled_by' => 'JTAN', 'cancelled_at' => '2026-07-03 08:00:00', 'cancel_reason' => 'Spoiled']);
        $deleted = $this->receipt(['or_no' => '0002', 'is_deleted' => 1, 'deleted_by' => 'JTAN', 'deleted_at' => '2026-07-03 08:00:00', 'delete_reason' => 'Not issued']);
        $imported = $this->receipt(['or_no' => '0003']);
        $batch = DB::table('legacy_import_batches')->insertGetId(['batch_code' => 'LI-1', 'source_name' => 'x', 'source_sha256' => str_repeat('a', 64), 'source_size' => 1, 'created_by' => 'T']);
        DB::table('legacy_import_records')->insert(['header_id' => $imported->id, 'or_no' => '0003', 'fingerprint' => str_repeat('b', 64), 'batch_id' => $batch, 'imported_at' => '2026-08-01 10:00:00']);

        $this->assertSame('Spoiled', $this->props($cancelled)['or']['cancelled']['reason']);
        $this->assertSame('Not issued', $this->props($deleted)['or']['deleted']['reason']);
        $this->assertSame('LI-1', $this->props($imported)['or']['imported']['batch']);
        $this->assertNull($this->props($cancelled)['or']['imported']);
    }

    public function test_print_history_states(): void
    {
        $oldReceipt = $this->receipt(['created_at' => '2026-05-01 09:00:00']);
        $this->assertSame('unknown', $this->props($oldReceipt)['print']['state']);

        $new = $this->receipt(['or_no' => '0002']);
        $this->assertSame('none', $this->props($new)['print']['state']);

        $this->printRequest($new, 'failed');
        $this->assertSame('none', $this->props($new)['print']['state']);

        $this->printRequest($new, 'document_sent');
        $print = $this->props($new)['print'];
        $this->assertSame('recorded', $print['state']);
        $this->assertSame(['PDF opened for printing', 'Print request failed'], collect($print['rows'])->pluck('status')->sort()->values()->all());
    }

    public function test_requests_for_an_earlier_deleted_receipt_with_the_same_number_are_included(): void
    {
        $or = $this->receipt();
        $this->printRequest($or, 'document_sent', null);

        $print = $this->props($or)['print'];

        $this->assertSame('recorded', $print['state']);
        $this->assertTrue($print['rows'][0]['earlier_receipt']);
    }

    public function test_the_page_is_never_cached_and_a_missing_receipt_is_a_404(): void
    {
        $or = $this->receipt();
        $user = User::factory()->create();

        $this->assertStringContainsString('no-store', $this->actingAs($user)->get("/or/{$or->id}")->headers->get('Cache-Control'));
        $this->actingAs($user)->get('/or/999999')->assertNotFound();
    }

    public function test_it_needs_the_issue_permission(): void
    {
        $this->get('/or/1')->assertRedirect('/login');
        $this->assertTrue(UserRole::CollectingOfficer->can(Permission::OrIssue));
    }
}
