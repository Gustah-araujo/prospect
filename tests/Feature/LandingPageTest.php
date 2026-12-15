<?php

declare(strict_types=1);

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Public landing page (`/lp`): standalone marketing surface, no auth.
 * Smoke coverage only — one GET route rendering the pricing model.
 */
class LandingPageTest extends TestCase
{
    public function test_guest_can_view_the_landing_page(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/Index')
                ->has('tiers', 3)
                ->has('features'));
    }

    public function test_landing_page_exposes_the_agreed_tier_prices(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/Index')
                ->where('tiers.0.name', 'Starter')
                ->where('tiers.0.monthly', 149)
                ->where('tiers.1.name', 'Pro')
                ->where('tiers.1.monthly', 399)
                ->where('tiers.2.name', 'Enterprise')
                ->where('tiers.2.monthly', null));
    }

    public function test_landing_page_is_public_without_authentication(): void
    {
        // No actingAs: a guest hitting `/lp` must get the page, not a
        // redirect to login (unlike the root `/`).
        $this->get('/lp')->assertOk();
    }
}
