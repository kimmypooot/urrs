<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** One issue form makes one receipt, however many times it is sent: a reply can be lost after the receipt was saved. */
class OrIssueOnceTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => '100', 'nature' => 'GENERAL FEE']);
        $this->user = User::factory()->create();
    }

    private function range(string $end = '0010'): void
    {
        DB::table('or_number_ranges')->insert(['office_id' => self::homeOffice(), 'range_start' => '0001', 'range_end' => $end, 'current_no' => '0001', 'is_active' => 1, 'created_by' => 'T']);
    }

    /** @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return $over + [
            'request_uid' => self::FORM, 'or_no' => '', 'or_date' => now()->toDateString(), 'fund_no' => '01', 'payor' => 'doe, jane', 'col_off' => 'rey uy', 'trans_type' => 1,
            'items' => [['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => 'GENERAL FEE', 'amount' => 150, 'origin' => 'user', 'qty' => 1]],
            'payees' => ['Ann'],
        ];
    }

    private function issue(array $over = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->user)->post('/or', $this->form($over));
    }

    private function assertAlreadyIssued(TestResponse $response, OrHeader $or): void
    {
        $response->assertRedirect("/or/{$or->id}")->assertSessionHas('status', fn ($m) => str_contains($m, "OR #{$or->or_no} was already issued"));
    }

    public function test_the_same_form_sent_again_opens_the_receipt_it_made(): void
    {
        $this->range();
        $this->issue()->assertSessionHas('status', 'Official Receipt issued successfully.');
        $or = OrHeader::sole();
        $this->get('/or/create')->assertInertia(fn ($p) => $p->where('issue.safeToResend', true));

        $this->assertAlreadyIssued($this->issue(), $or);

        $this->assertSame([1, 1, 1], [OrHeader::count(), DB::table('or_items')->count(), DB::table('or_payees')->count()]);
        $this->assertSame('0002', DB::table('or_number_ranges')->value('current_no'));
        $this->assertSame(1, DB::table('audit_log')->where('event_type', 'or_create')->count());
    }

    public function test_a_form_changed_before_it_is_sent_again_still_makes_no_second_receipt(): void
    {
        $this->range();
        $this->issue();

        $this->assertAlreadyIssued($this->issue(['payor' => 'someone else']), OrHeader::sole());
        $this->assertSame('DOE, JANE', OrHeader::sole()->payor);
    }

    public function test_sending_again_works_when_the_receipt_took_the_last_number_or_a_typed_one(): void
    {
        $this->range('0002');
        $typed = ['or_no' => '0002', 'or_no_manual' => true];
        $this->issue($typed);
        $this->assertAlreadyIssued($this->issue($typed), OrHeader::sole());

        $last = ['request_uid' => str_repeat('b', 32)];
        $this->issue($last);
        $this->assertAlreadyIssued($this->issue($last), OrHeader::where('or_no', '0001')->sole());
        $this->assertSame(2, OrHeader::count());
    }

    public function test_a_new_form_with_the_same_details_is_a_new_receipt(): void
    {
        $this->range();
        $this->issue();
        $this->issue(['request_uid' => str_repeat('b', 32)])->assertSessionHas('status', 'Official Receipt issued successfully.');

        $this->assertSame(['0001', '0002'], OrHeader::orderBy('or_no')->pluck('or_no')->all());
    }

    public function test_a_refused_form_can_be_corrected_and_sent_again(): void
    {
        $this->issue()->assertSessionHas('error');
        $this->range();

        $this->issue()->assertSessionHas('status', 'Official Receipt issued successfully.');
        $this->assertSame(1, OrHeader::count());
    }

    public function test_a_form_whose_receipt_was_deleted_is_refused_and_says_so(): void
    {
        $this->range();
        $this->issue();
        OrHeader::query()->update(['is_deleted' => 1]);

        $this->issue()->assertSessionHas('error', fn ($m) => str_contains($m, 'OR #0001') && str_contains($m, 'deleted'));
        $this->assertSame(1, OrHeader::count());
    }

    public function test_another_person_cannot_use_a_form_to_reach_its_receipt(): void
    {
        $this->range();
        $this->issue();

        $this->withoutExceptionHandling();
        try {
            $this->issue([], User::factory()->create());
            $this->fail('The form was accepted from another person.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame([1, '0002'], [OrHeader::count(), DB::table('or_number_ranges')->value('current_no')]);
        }
    }

    public function test_a_malformed_form_id_is_refused(): void
    {
        $this->range();
        $this->issue(['request_uid' => 'x'])->assertSessionHasErrors('request_uid');
        $this->assertSame(0, OrHeader::count());
    }

    public function test_receipts_are_still_issued_before_the_database_is_updated(): void
    {
        $this->range();
        Schema::partialMock()->shouldReceive('hasColumn')->andReturnUsing(fn ($table, $column) => $column !== 'request_uid');
        Schema::shouldReceive('hasTable')->andReturnTrue();

        $this->issue()->assertSessionHas('status', 'Official Receipt issued successfully.');

        $this->assertNull(OrHeader::sole()->request_uid);
        $this->get('/or/create')->assertInertia(fn ($p) => $p->where('issue.safeToResend', false));
    }
}
