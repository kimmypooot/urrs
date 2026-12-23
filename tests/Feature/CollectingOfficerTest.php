<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CollectingOfficerTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'http://imis.test/api/v1/urrs';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.imis.api_url' => self::API, 'services.imis.api_token' => 'tok']);
        $this->admin = User::factory()->administrator()->create(['imis_user_id' => 7, 'office_id' => null]);
    }

    /** @return array<string, mixed> */
    private function officer(array $over = []): array
    {
        return $over + ['id' => 21, 'username' => 'ana', 'name' => 'Ana Cruz', 'position' => 'AO II', 'email' => 'a@x', 'role' => 'URRS Collecting Officer', 'role_code' => 'collecting-officer', 'office_name' => 'CSC Field Office - Samar', 'office_code' => 'SFO'];
    }

    private function fakeUsers(array $officers, array $offices = []): void
    {
        Http::fake([self::API.'/users' => Http::response(['data' => $officers, 'offices' => $offices])]);
    }

    public function test_only_an_administrator_opens_the_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/officers')->assertForbidden();
    }

    public function test_it_lists_the_officers_imis_reports(): void
    {
        $this->fakeUsers([$this->officer()]);

        $this->actingAs($this->admin)->get('/officers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Officers/Index')->where('officers.0.name', 'Ana Cruz')->where('officers.0.office_known', false)->where('connected', true));
    }

    public function test_an_unreachable_imis_shows_an_error_and_not_a_crash(): void
    {
        Http::fake([self::API.'/users' => Http::response(['message' => 'Unauthorized.'], 401)]);

        $this->actingAs($this->admin)->get('/officers')->assertOk()->assertInertia(fn (Assert $page) => $page->where('error', 'Unauthorized.')->where('officers', []));
    }

    public function test_a_role_change_goes_to_imis_naming_the_person_who_made_it(): void
    {
        Http::fake([self::API.'/users/21/role' => Http::response(['data' => $this->officer(['role_code' => 'administrator'])])]);

        $this->actingAs($this->admin)->put('/officers/21/role', ['role_code' => 'administrator'])->assertSessionHas('status');

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['acting_user_id'] === 7 && $r['role_code'] === 'administrator' && $r->hasHeader('Authorization', 'Bearer tok'));
    }

    public function test_an_unknown_role_is_not_sent(): void
    {
        Http::fake();

        $this->actingAs($this->admin)->put('/officers/21/role', ['role_code' => 'nonsense'])->assertSessionHasErrors('role_code');
        Http::assertNothingSent();
    }

    public function test_what_imis_refuses_is_shown_and_nothing_changes_here(): void
    {
        Http::fake([self::API.'/users/21/reassign' => Http::response(['message' => 'You may not record reassignments in IMIS. Ask HR to do it.'], 403)]);

        $this->actingAs($this->admin)->post('/officers/21/reassign', ['to_unit_id' => 5, 'effective_date' => '2026-12-20'])
            ->assertSessionHas('error', 'You may not record reassignments in IMIS. Ask HR to do it.');
    }

    public function test_a_reassignment_is_sent_to_imis(): void
    {
        Http::fake([self::API.'/users/21/reassign' => Http::response(['data' => $this->officer(['office_code' => 'BFO'])])]);

        $this->actingAs($this->admin)->post('/officers/21/reassign', ['to_unit_id' => 5, 'effective_date' => '2026-12-20', 'order_number' => 'RO-1'])->assertSessionHas('status');

        Http::assertSent(fn (Request $r) => $r['to_unit_id'] === 5 && $r['order_number'] === 'RO-1' && $r['acting_user_id'] === 7);
    }

    public function test_sync_adds_the_offices_and_moves_the_officers_who_already_signed_in(): void
    {
        $existing = Office::find(\DB::table('offices')->insertGetId(['office_name' => 'CSC Field Office - Samar', 'office_address' => 'Catbalogan', 'contact_details' => 'N/A']));
        $ana = User::factory()->create(['imis_user_id' => 21, 'role' => UserRole::CollectingOfficer, 'office_id' => null]);
        $this->fakeUsers([$this->officer(['role_code' => 'administrator'])], [
            ['id' => 1, 'code' => 'SFO', 'name' => 'CSC Field Office - Samar', 'type' => 'field_office'],
            ['id' => 2, 'code' => 'HRD', 'name' => 'Human Resource Division', 'type' => 'regional_support_unit'],
        ]);

        $this->actingAs($this->admin)->post('/officers/sync')->assertSessionHas('status');

        $this->assertSame('SFO', $existing->fresh()->imis_code);
        $this->assertSame(1, Office::where('imis_code', 'HRD')->count());
        $this->assertSame($existing->id, $ana->fresh()->office_id);
        $this->assertSame(UserRole::Administrator, $ana->fresh()->role);

        $this->post('/officers/sync');
        $this->assertSame(1, Office::where('imis_code', 'HRD')->count());
    }

    public function test_sync_adds_only_offices_that_have_a_cashier_and_corrects_names(): void
    {
        $id = DB::table('offices')->insertGetId(['office_name' => 'CSC Field Office-Eastern Samar', 'imis_code' => 'ESFO', 'office_address' => 'A', 'contact_details' => 'N/A']);
        $this->fakeUsers([], [
            ['id' => 1, 'code' => 'ESFO', 'name' => 'CSC Field Office - Eastern Samar', 'type' => 'field_office', 'plantilla_only' => false],
            ['id' => 2, 'code' => 'ESD', 'name' => 'Examination Services Division', 'type' => 'regional_support_unit'],
            ['id' => 3, 'code' => 'MSD', 'name' => 'Management Services Division', 'type' => 'regional_support_unit'],
            ['id' => 4, 'code' => 'HRD', 'name' => 'Human Resource Division', 'type' => 'regional_support_unit'],
            ['id' => 5, 'code' => 'ORD', 'name' => 'Office of the Regional Director', 'type' => 'regional_support_unit'],
            ['id' => 6, 'code' => 'PSED', 'name' => 'Policies and Systems Evaluation Division', 'type' => 'regional_support_unit'],
            ['id' => 7, 'code' => 'LFO', 'name' => 'CSC Field Office - Leyte', 'type' => 'field_office', 'plantilla_only' => true],
            ['id' => 8, 'code' => 'LFO-I', 'name' => 'CSC Field Office - Leyte (Tacloban)', 'type' => 'field_office', 'plantilla_only' => false],
            ['id' => 9, 'code' => 'WLSO', 'name' => 'CSC Satellite Office - Western Leyte', 'type' => 'satellite_office'],
        ]);

        $this->actingAs($this->admin)->post('/officers/sync')->assertSessionHas('status');

        $this->assertEqualsCanonicalizing(['ESFO', 'ESD', 'MSD', 'HRD', 'LFO-I', 'WLSO'], Office::pluck('imis_code')->all());
        $this->assertSame('CSC Field Office - Eastern Samar', Office::find($id)->office_name);
    }

    public function test_an_administrator_is_never_flagged_for_an_office_urrs_lacks(): void
    {
        $this->fakeUsers([
            $this->officer(['id' => 30, 'role_code' => 'administrator', 'office_code' => 'PSED']),
            $this->officer(['id' => 31, 'office_code' => 'PSED']),
        ]);

        $this->actingAs($this->admin)->get('/officers')->assertInertia(fn (Assert $page) => $page
            ->where('officers.0.office_known', true)->where('officers.1.office_known', false));

        $this->assertSame(0, (int) $this->actingAs($this->admin)->get('/office')->viewData('page')['props']['unassigned']);
    }
}
