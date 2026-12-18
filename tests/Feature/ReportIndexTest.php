<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_person_sees_only_the_reports_their_role_allows(): void
    {
        $labels = fn (User $u) => collect($this->actingAs($u)->get('/reports')->assertOk()->viewData('page')['props']['reports'])->pluck('label')->all();

        $admin = $labels(User::factory()->administrator()->create());
        $officer = $labels(User::factory()->create());

        $this->assertCount(9, $admin);
        $this->assertContains('Collections & Deposits', $admin);
        $this->assertContains('Collections & Deposits', $officer);
        $this->assertCount(9, $officer);
        $this->assertContains('Daily Collection', $officer);
    }

    public function test_every_card_has_a_description_and_a_link(): void
    {
        $this->actingAs(User::factory()->administrator()->create())->get('/reports')
            ->assertInertia(fn (Assert $page) => $page->component('Reports/Index')->has('reports', 9, fn (Assert $r) => $r->where('description', fn ($d) => $d !== '')->where('href', fn ($h) => str_starts_with($h, '/'))->etc()));
    }
}
