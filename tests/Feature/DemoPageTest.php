<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DemoPageTest extends TestCase
{
    public function test_demo_video_page_is_public(): void
    {
        $this->get('/ukazka')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Demo'));

        $this->assertFileExists(public_path('video/campusbox-ukazka.mp4'));
    }
}
