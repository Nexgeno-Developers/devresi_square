<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LegalPagesHttpTest extends TestCase
{
    use DatabaseTransactions;

    public function test_privacy_terms_and_cookie_policy_are_public_in_pre_launch_and_after_launch(): void
    {
        foreach ([true, false] as $prelaunch) {
            config(['prelaunch.enabled' => $prelaunch]);

            $this->get('/privacy-policy')->assertOk()->assertSee('ResiSquare Privacy Policy')->assertSee("Information Commissioner's Office", false)->assertSee('14713050');
            $this->get('/terms')->assertOk()->assertSee('ResiSquare Terms of Service')->assertSee('30. Contact us')->assertSee('England and Wales');
            $this->get('/cookie-policy')->assertOk()->assertSee('ResiSquare Cookie Policy')->assertSee('rs_cookie_consent')->assertSee('XSRF-TOKEN');
            $this->get('/privacy')->assertRedirect('/privacy-policy');
        }
    }

    public function test_public_footers_show_the_company_and_all_legal_links(): void
    {
        foreach ([true, false] as $prelaunch) {
            config(['prelaunch.enabled' => $prelaunch, 'prelaunch.pricing_public' => false]);

            foreach ([route('home'), route('pricing')] as $page) {
                $this->get($page)->assertOk()
                    ->assertSee('RESISQUARE LTD. All rights reserved.')
                    ->assertSee('Company number 14713050')
                    ->assertSee('128 City Road, London, United Kingdom, EC1V 2NX')
                    ->assertSee('href="'.route('privacy').'"', false)
                    ->assertSee('href="'.route('terms').'"', false)
                    ->assertSee('href="'.route('cookie.policy').'"', false)
                    ->assertSee('data-cookie-settings', false);
            }
        }
    }

    public function test_cookie_banner_offers_reject_as_easily_as_accept_and_loads_no_trackers(): void
    {
        $page = $this->get(route('home'))->assertOk();
        $page->assertSee('Your privacy matters')
            ->assertSee('data-cc-accept', false)
            ->assertSee('data-cc-reject', false)
            ->assertSee('data-cc-manage', false);

        $html = $page->getContent();
        // Optional toggles start off, and nothing optional loads before a choice.
        $this->assertDoesNotMatchRegularExpression('/data-cc-toggle="[a-z]+"[^>]*\bchecked\b/', $html);
        foreach (['googletagmanager', 'gtag(', 'fbq(', 'connect.facebook.net', 'snap.licdn.com'] as $tracker) {
            $this->assertStringNotContainsString($tracker, $html);
        }
    }

    public function test_pricing_page_has_one_visible_form_and_the_demo_dialog_waits_in_a_template(): void
    {
        config(['prelaunch.enabled' => true, 'prelaunch.pricing_public' => false]);
        $html = $this->get(route('pricing'))->assertOk()->getContent();

        $outsideTemplates = preg_replace('#<template\b.*?</template>#s', '', $html);
        $this->assertSame(1, substr_count($outsideTemplates, '<form'), 'Only the early-access form is part of the page.');
        $this->assertStringContainsString('<template id="demo-dialog-template">', $html);
        $this->assertStringContainsString('Compliance', $html);
        $this->assertStringContainsString('Calendar', $html);
    }

    public function test_homepage_copy(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('updated this morning')
            ->assertSee('The problem')
            ->assertSee('Across 4 countries')
            ->assertDontSee('Across 4 cities')
            ->assertDontSee('October')
            ->assertDontSee('The operating cost');
    }

    public function test_pre_launch_pages_have_no_sign_in_or_sign_up_links(): void
    {
        $signIn = 'href="'.route('login').'"';
        $signUp = 'href="'.route('register').'"';

        foreach ([false, true] as $pricingPublic) {
            config(['prelaunch.enabled' => true, 'prelaunch.pricing_public' => $pricingPublic]);

            foreach ([route('home'), route('pricing'), route('coming-soon'), route('privacy'), route('terms'), route('cookie.policy')] as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                $this->assertStringNotContainsString($signIn, $html, $page.' links to sign in during pre-launch.');
                $this->assertStringNotContainsString($signUp, $html, $page.' links to sign up during pre-launch.');
                $this->assertStringNotContainsString(route('register').'?plan_id', $html, $page.' links to a plan sign-up during pre-launch.');
            }
        }

        // After launch the home page and the plans page offer them again.
        config(['prelaunch.enabled' => false, 'prelaunch.pricing_public' => true]);
        $this->get(route('home'))->assertSee($signIn, false)->assertSee($signUp, false);
        $this->get(route('pricing'))->assertSee('Start Free Trial');
    }
}
