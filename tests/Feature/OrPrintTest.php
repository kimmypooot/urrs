<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\OrPrintRequest;
use App\Models\User;
use App\Services\Lx300Printer;
use App\Support\AmountInWords;
use App\Support\OrEscp;
use App\Support\OrPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrPrintTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        $this->user = User::factory()->create(['username' => 'a-user-name-longer-than-twenty']);
    }

    private function receipt(string $orNo = '0001', array $over = []): OrHeader
    {
        $or = OrHeader::forceCreate($over + [
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'DOE, JANE',
            'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 1250.5, 'trans_type' => 1, 'col_off' => 'REY UY', 'created_by' => 'T',
        ]);
        OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => '2026-07-01', 'fund_no' => '01', 'fund_desc' => 'G', 'code' => '613-01', 'nature' => 'CERTIFICATION', 'descript' => 'CERTIFICATION (2 copies)', 'amount' => 1250.5]);

        return $or;
    }

    private function uid(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function request(OrHeader $or, array $over = [])
    {
        return $this->actingAs($this->user)->postJson("/or/{$or->id}/print-request", $over + ['expected_or_no' => $or->or_no, 'request_uid' => $this->uid(), 'output' => 'pdf']);
    }

    public function test_the_check_says_what_will_be_printed_and_whether_to_preview(): void
    {
        $or = $this->receipt();

        $json = $this->actingAs($this->user)->getJson("/or/{$or->id}/print-check")->assertOk()->assertHeader('Cache-Control')->json();

        $this->assertSame(['id' => $or->id, 'or_no' => '0001', 'payor' => 'DOE, JANE', 'total' => '₱ 1,250.50', 'confirm_before_print' => true], collect($json)->only(['id', 'or_no', 'payor', 'total', 'confirm_before_print'])->all());
        $this->assertFalse($json['history']['recorded']);

        DB::table('settings')->insert(['setting_key' => 'or_print_confirm', 'setting_value' => '0']);
        $this->assertFalse($this->getJson("/or/{$or->id}/print-check")->json('confirm_before_print'));
    }

    public function test_a_request_is_recorded_once_and_returns_the_document_link(): void
    {
        $or = $this->receipt();
        $uid = $this->uid();

        $first = $this->request($or, ['request_uid' => $uid])->assertOk()->json();
        $this->assertSame(['ok' => true, 'action' => 'print', 'repeated' => false, 'url' => "/or/{$or->id}/pdf?pr={$uid}"], collect($first)->only(['ok', 'action', 'repeated', 'url'])->all());

        $again = $this->request($or, ['request_uid' => $uid])->assertOk()->json();
        $this->assertTrue($again['repeated'], 'The same request id is not recorded twice.');
        $this->assertSame(1, OrPrintRequest::count());
        $this->assertSame(['initiated', $this->user->username, 'print'], [OrPrintRequest::first()->status, OrPrintRequest::first()->requested_by, OrPrintRequest::first()->action]);
    }

    public function test_a_second_print_needs_confirmation_and_is_then_a_reprint(): void
    {
        $or = $this->receipt();
        $this->request($or)->assertOk();

        $this->request($or)->assertStatus(409)->assertJsonPath('reason', 'needs_confirmation')->assertJsonPath('history.attempts', 1);
        $this->assertSame(1, OrPrintRequest::count());

        $this->request($or, ['confirm_reprint' => true])->assertOk()->assertJsonPath('action', 'reprint');
        $this->assertSame(2, OrPrintRequest::count());
    }

    public function test_a_screen_that_is_out_of_date_prints_nothing(): void
    {
        $or = $this->receipt();

        $this->request($or, ['expected_or_no' => '0099'])->assertStatus(409)->assertJsonPath('reason', 'mismatch');
        $this->request($or, ['request_uid' => 'not-a-uid'])->assertStatus(422)->assertJsonPath('reason', 'invalid');
        $this->request($or, ['output' => 'html'])->assertStatus(422);
        $this->assertSame(0, OrPrintRequest::count());
    }

    public function test_a_request_id_cannot_be_borrowed_for_another_receipt(): void
    {
        $one = $this->receipt('0001');
        $two = $this->receipt('0002');
        $uid = $this->uid();
        $this->request($one, ['request_uid' => $uid])->assertOk();

        $this->request($two, ['expected_or_no' => '0002', 'request_uid' => $uid])->assertStatus(409)->assertJsonPath('reason', 'mismatch');
        $this->assertSame(1, OrPrintRequest::count());
    }

    public function test_an_imported_receipt_cannot_be_printed(): void
    {
        $or = $this->receipt();
        $batch = DB::table('legacy_import_batches')->insertGetId(['batch_code' => 'LI-1', 'source_name' => 'x', 'source_sha256' => str_repeat('a', 64), 'source_size' => 1, 'created_by' => 'T']);
        DB::table('legacy_import_records')->insert(['header_id' => $or->id, 'or_no' => '0001', 'fingerprint' => str_repeat('b', 64), 'batch_id' => $batch]);

        $this->actingAs($this->user)->getJson("/or/{$or->id}/print-check")->assertForbidden()->assertJsonPath('reason', 'imported');
        $this->request($or)->assertForbidden();
        $this->get("/or/{$or->id}/pdf")->assertRedirect("/or/{$or->id}")->assertSessionHas('error');
        $this->assertSame(0, OrPrintRequest::count());
    }

    public function test_the_pdf_opens_and_marks_its_request_sent(): void
    {
        $or = $this->receipt();
        $uid = $this->request($or)->json('url');

        $response = $this->get($uid)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('inline; filename="OR_0001_', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('document_sent', OrPrintRequest::first()->status);
    }

    public function test_a_pdf_link_that_belongs_to_another_receipt_user_or_output_is_refused(): void
    {
        $one = $this->receipt('0001');
        $two = $this->receipt('0002');
        $url = $this->request($one)->json('url');

        $this->get(str_replace("/or/{$one->id}/", "/or/{$two->id}/", $url))->assertRedirect("/or/{$two->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'does not belong to OR No. 0002'));
        $this->get(str_replace('/pdf', '/escp', $url))->assertRedirect()->assertSessionHas('error');
        $this->actingAs(User::factory()->create())->get($url)->assertRedirect()->assertSessionHas('error');
        $this->assertSame('initiated', OrPrintRequest::first()->status);
    }

    public function test_the_pdf_without_a_request_still_opens_and_records_nothing(): void
    {
        $or = $this->receipt();

        $this->actingAs($this->user)->get("/or/{$or->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/or/{$or->id}/pdf?download=1")->assertHeader('Content-Disposition');
        $this->assertSame(0, OrPrintRequest::count());
    }

    public function test_the_lx300_link_sends_nothing_without_a_fresh_unused_request(): void
    {
        $or = $this->receipt();

        $this->actingAs($this->user)->get("/or/{$or->id}/escp")->assertRedirect("/or/{$or->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'nothing was sent'));

        $url = $this->request($or, ['output' => 'escp'])->json('url');
        OrPrintRequest::query()->update(['requested_at' => now()->subMinutes(11)]);
        $this->get($url)->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'more than 10 minutes old'));
        $this->assertSame(['failed', 'request_expired'], [OrPrintRequest::first()->status, OrPrintRequest::first()->failure_code]);

        $this->get($url)->assertSessionHas('error', fn ($m) => str_contains($m, 'already processed'));
    }

    public function test_a_printer_setting_that_is_not_a_printer_is_refused_and_recorded_as_failed(): void
    {
        $or = $this->receipt();
        DB::table('settings')->insert(['setting_key' => 'lx300_printer', 'setting_value' => 'LX-300']); // a bare name would make `copy` write a file
        $url = $this->request($or, ['output' => 'escp'])->json('url');

        $this->get($url)->assertRedirect("/or/{$or->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'shared path'));

        $this->assertSame(['failed', 'printer_setting'], [OrPrintRequest::first()->status, OrPrintRequest::first()->failure_code]);
        $this->assertSame([], glob(storage_path('app/spool/*.prn')), 'No job file is left behind.');
    }

    public function test_the_printer_target_and_copy_result_are_judged_strictly(): void
    {
        foreach (['\\\\server\\LX300' => 'unc', '//server/LX300' => 'unc', 'LPT1' => 'device', 'COM2' => 'device', 'PRN' => 'device',
            'lpt1' => 'device', 'LPT1:' => 'invalid', 'LX-300' => 'invalid', '' => 'invalid', '\\\\server' => 'invalid', 'LPT1 & calc' => 'invalid', '\\\\s\\p"; rm' => 'invalid'] as $setting => $expected) {
            $this->assertSame($expected, Lx300Printer::target($setting), "'{$setting}'");
        }
        $this->assertTrue(Lx300Printer::copySucceeded("        1 file(s) copied.\r\n"));
        $this->assertFalse(Lx300Printer::copySucceeded('        0 file(s) copied.'));
    }

    public function test_the_documents_carry_the_receipt(): void
    {
        $or = $this->receipt('0001', ['trans_type' => 2, 'chk_bank' => 'LANDBANK', 'chk_no' => '2049611', 'chk_date' => '2026-06-30']);
        $or->payees()->create(['seq' => 1, 'payee_name' => 'Ann']);

        $pdf = OrPdf::render($or->fresh());
        $this->assertStringStartsWith('%PDF', $pdf);
        foreach (['OR Number: 0001', 'DOE, JANE', 'July 01, 2026 (Wednesday)', 'CERTIFICATION (2 copies)', '1,250.50', 'LANDBANK', '06/30/2026', 'REY UY', '1. ANN', 'One Thousand Two Hundred Fifty Pesos and', 'Fifty/100 only'] as $text) {
            $this->assertStringContainsString($text, str_replace(['\\(', '\\)'], ['(', ')'], str_replace('  ', ' ', $pdf)), $text);
        }
        $this->assertStringNotContainsString('CANCELLED', $pdf);

        $escp = OrEscp::render($or->fresh());
        $this->assertStringStartsWith("\x1B@\x1BP\x1BU\x01\x1Bl\x00", $escp);
        $this->assertStringEndsWith("\r\x0C", $escp);
        foreach (['OR Number: 0001', 'DOE, JANE', 'CERTIFICATION', '613-01', '1,250.50', 'LANDBANK', '2049611', '06/30/2026', 'REY UY', '1. ANN'] as $text) {
            $this->assertStringContainsString($text, $escp, $text);
        }

        $or->forceFill(['is_cancelled' => 1])->save();
        $this->assertStringContainsString('CANCELLED', OrPdf::render($or->fresh()));
    }

    public function test_long_descriptions_use_rows_and_never_run_over_the_total(): void
    {
        $or = $this->receipt();
        $or->items()->delete();
        foreach (range(1, 12) as $n) {
            OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '01', 'fund_desc' => 'G', 'code' => "c{$n}", 'nature' => "FEE NUMBER {$n}", 'descript' => "A LONG DESCRIPTION FOR FEE NUMBER {$n} THAT WRAPS", 'amount' => $n]);
        }

        $escp = OrEscp::render($or->fresh());

        $this->assertStringContainsString('c1 ', $escp);
        $this->assertStringNotContainsString('c12', $escp, 'Rows past the total are dropped, not printed over it.');
        $this->assertSame(1, substr_count($escp, "\x0C"));
    }

    public function test_amounts_are_written_in_words(): void
    {
        $this->assertSame('Zero Pesos and 0/100 only', AmountInWords::of(0));
        $this->assertSame('Seven Thousand Five Hundred Pesos and 0/100 only', str_replace('  ', ' ', AmountInWords::of(7500)));
        $this->assertSame('Nineteen Pesos and Ninety Nine/100 only', AmountInWords::of(19.99));
        $this->assertStringContainsString('Million', AmountInWords::of(2882146.25));
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->getJson('/or/1/print-check')->assertUnauthorized();
        $this->postJson('/or/1/print-request', [])->assertUnauthorized();
        $this->get('/or/1/pdf')->assertRedirect('/login');
        $this->get('/or/1/escp')->assertRedirect('/login');
    }
}
