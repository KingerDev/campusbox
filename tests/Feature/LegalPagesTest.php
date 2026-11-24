<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_privacy_policy_is_public(): void
    {
        $this->get('/ochrana-osobnych-udajov')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Legal/Privacy'));
    }

    public function test_terms_are_public(): void
    {
        $this->get('/obchodne-podmienky')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Legal/Terms'));
    }
}
