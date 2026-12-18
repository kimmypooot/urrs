<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_an_unknown_page_renders_the_shared_not_found_page(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('Errors/Show')->where('status', 404));
    }

    public function test_json_requests_keep_the_default_error_response(): void
    {
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonMissingPath('component');
    }
}
