<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_documents_render_with_a_contents_list(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        foreach (['manual', 'whats-new'] as $p) {
            $this->get("/docs/{$p}")->assertOk()->assertInertia(fn ($page) => $page->component('Docs/Show')->where('html', fn ($h) => str_contains($h, '<h2 id=') || str_contains($h, '<h1')));
        }
        $this->get('/docs/whats-new')->assertInertia(fn ($page) => $page->where('html', fn ($h) => str_contains($h, 'Version 3.0.0')));
    }

    public function test_a_collecting_officer_reads_the_manual(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/docs/manual')->assertOk();
        $this->get('/docs/deployment')->assertNotFound();
    }
}
