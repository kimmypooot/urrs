<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_sign_in_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_an_administrator_sees_every_group_and_a_collecting_officer_only_theirs(): void
    {
        $admin = User::factory()->administrator()->create();
        $officer = User::factory()->create();

        $groups = fn (User $user) => collect($this->actingAs($user)->get('/dashboard')->viewData('page')['props']['navigation'])
            ->pluck('group')->filter()->values()->all();

        $this->assertSame(['Reports', 'Maintenance', 'Import & Export', 'Administration', 'Documentation'], $groups($admin));
        $this->assertSame(['Reports', 'Maintenance', 'Import & Export', 'Documentation'], $groups($officer));
        $this->assertTrue(collect($this->actingAs($officer)->get('/dashboard')->viewData('page')['props']['navigation'])->contains('label', 'Official Receipts'));
    }

    public function test_a_page_is_open_only_to_the_permission_it_names(): void
    {
        $officer = User::factory()->create(['role' => UserRole::AlternateCashier]);

        $this->actingAs($officer)->get('/docs/manual')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Docs/Show'));
        $this->actingAs($officer)->get('/maintenance/funds')->assertForbidden();
        $this->actingAs($officer)->get('/maintenance/legacy-import')->assertForbidden();

        $this->actingAs(User::factory()->administrator()->create())->get('/maintenance/legacy-import')->assertOk();
    }

    public function test_the_collecting_officer_holds_a_subset_of_the_administrator(): void
    {
        foreach (UserRole::CollectingOfficer->permissions() as $permission) {
            $this->assertTrue(UserRole::Administrator->can($permission));
        }
        $this->assertSame(Permission::cases(), UserRole::Administrator->permissions());
    }
}
