<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LegalPagesHttpTest extends TestCase
{
    use DatabaseTransactions;

    public function test_privacy_and_terms_are_public_in_pre_launch_and_after_launch(): void
    {
        foreach ([true, false] as $prelaunch) {
            config(['prelaunch.enabled' => $prelaunch]);

            $this->get(route('privacy'))->assertOk()->assertSee('Privacy policy')->assertSee('Information Commissioner');
            $this->get(route('terms'))->assertOk()->assertSee('Terms of service')->assertSee('England and Wales');
        }
    }

    public function test_public_footers_link_to_privacy_and_terms(): void
    {
        foreach ([true, false] as $prelaunch) {
            config(['prelaunch.enabled' => $prelaunch, 'prelaunch.pricing_public' => false]);

            foreach ([route('home'), route('pricing')] as $page) {
                $this->get($page)->assertOk()
                    ->assertSee('href="'.route('privacy').'"', false)
                    ->assertSee('href="'.route('terms').'"', false);
            }
        }
    }

    public function test_homepage_demo_has_no_fixed_month(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('updated this morning')
            ->assertSee('The problem')
            ->assertDontSee('October')
            ->assertDontSee('The operating cost');
    }
}
