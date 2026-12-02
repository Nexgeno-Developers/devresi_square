<?php

namespace Tests\Feature;

use App\Mail\TeamLeadMail;
use App\Models\FormSubmission;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrelaunchAndDemoBookingTest extends TestCase
{
    use DatabaseTransactions;

    private const EVENT = 'https://calendly.com/resisquare/demo';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_before_launch_every_sign_in_and_sign_up_page_shows_coming_soon(): void
    {
        config(['prelaunch.enabled' => true]);
        $soon = route('coming-soon');

        foreach ([
            route('login'),
            route('register'),
            route('register', ['plan_id' => 1, 'billing_cycle' => 'monthly', 'account_type' => 'landlord']),
            route('register.contractor'),
            route('register.verify.otp'),
            route('password.request'),
            route('password.reset.form', 'abc123'),
            route('contractor.claim', 1),
        ] as $url) {
            $this->get($url)->assertRedirect($soon);
        }
    }

    public function test_before_launch_nothing_can_be_submitted_to_sign_in_or_sign_up(): void
    {
        config(['prelaunch.enabled' => true]);
        $email = 'early-'.uniqid().'@example.com';
        $user = $this->user('Landlord');

        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'Password123!'])->assertRedirect(route('coming-soon'));
        $this->assertGuest();
        $this->post(route('register.post'), ['email' => $email])->assertRedirect(route('coming-soon'));
        $this->postJson(route('register.post'), ['email' => $email])->assertForbidden();
        $this->post(route('register.contractor.post'), ['email' => $email])->assertRedirect(route('coming-soon'));
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect(route('coming-soon'));
        $this->assertFalse(Registration::query()->where('email', $email)->exists());
        Mail::assertNothingSent();
    }

    public function test_the_coming_soon_page_offers_the_demo_form_and_public_pages_stay_open(): void
    {
        config(['prelaunch.enabled' => true]);

        $this->get(route('coming-soon'))
            ->assertOk()
            ->assertSee('launching shortly', false)
            ->assertSee('data-demo-open', false)
            ->assertSee('id="demo-dialog"', false)
            ->assertSee(route('form.submit', 'book_demo'), false)
            ->assertSee('asset/js/book-demo.js', false)
            ->assertSee('name="robots" content="noindex"', false);
        $this->get(route('home'))->assertOk()->assertSee('id="demo-dialog"', false);
        $this->get(route('pricing'))->assertOk()->assertSee('data-book-demo', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee(route('login'), false)->assertDontSee(route('register'), false);
        // Machine-to-machine endpoints are not sign-in pages.
        $this->postJson(route('stripe.webhook'), [])->assertStatus(400);
    }

    public function test_before_launch_only_a_super_admin_can_sign_in_at_the_admin_address(): void
    {
        config(['prelaunch.enabled' => true]);

        $this->get(route('backend.login'))
            ->assertOk()
            ->assertSee('Administrator sign in')
            ->assertSee('action="'.route('backend.login.post').'"', false)
            ->assertDontSee('Contractor sign up')
            ->assertDontSee('Forgot password?');

        $landlord = $this->user('Landlord');
        $this->from(route('backend.login'))
            ->post(route('backend.login.post'), ['email' => $landlord->email, 'password' => 'Password123!'])
            ->assertRedirect(route('backend.login'))
            ->assertSessionHas('error', 'ResiSquare is not open yet. Only administrators can sign in.');
        $this->assertGuest();

        $admin = $this->user('Super Admin');
        $this->post(route('backend.login.post'), ['email' => $admin->email, 'password' => 'Password123!'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_after_launch_the_site_behaves_as_before(): void
    {
        config(['prelaunch.enabled' => false]);

        $this->get(route('login'))->assertOk()->assertSee('Contractor sign up');
        $this->get(route('register.contractor'))->assertOk();
        $this->get(route('backend.login'))->assertRedirect(route('login'));
        $this->get(route('coming-soon'))->assertRedirect(route('home'));
        $this->get('/sitemap.xml')->assertSee(route('login'), false);
    }

    public function test_without_calendly_the_demo_form_stays_a_date_and_time_enquiry(): void
    {
        config(['services.calendly.url' => null]);

        $page = $this->get(route('pricing'))->assertOk()
            ->assertSee('name="demo_time"', false);
        $this->assertStringNotContainsString('calendly.com', (string) $page->headers->get('Content-Security-Policy'));

        $this->demo()->assertOk()->assertJsonMissingPath('calendly');

        // Anything that is not a Calendly address is ignored rather than half working.
        config(['services.calendly.url' => 'https://example.com/book']);
        $this->demo()->assertOk()->assertJsonMissingPath('calendly');
    }

    public function test_with_calendly_the_enquiry_is_saved_and_a_meeting_can_be_picked(): void
    {
        config(['services.calendly.url' => self::EVENT]);
        $date = now()->addDays(10);

        $page = $this->get(route('home'))->assertOk()
            ->assertSee('Register your interest')
            ->assertDontSee('name="demo_time"', false);
        $policy = (string) $page->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-src 'self' https://calendly.com", $policy);
        $this->assertStringContainsString('https://assets.calendly.com', $policy);
        $this->get(route('pricing'))->assertOk()
            ->assertSee('Continue to pick a time')
            ->assertDontSee('name="demo_time"', false);

        $response = $this->demo(['demo_date' => $date->format('Y-m-d')])
            ->assertOk()
            ->assertJsonPath('calendly.url', self::EVENT.'?month='.$date->format('Y-m').'&date='.$date->format('Y-m-d'))
            ->assertJsonPath('calendly.prefill.name', 'Dana Visitor')
            ->assertJsonPath('calendly.prefill.email', 'dana@example.com');

        $submission = FormSubmission::query()->latest('id')->firstOrFail();
        $this->assertNull($submission->meeting_booked_at);
        $bookedUrl = $response->json('calendly.booked_url');
        $booking = [
            'event_uri' => 'https://api.calendly.com/scheduled_events/EV1',
            'invitee_uri' => 'https://api.calendly.com/scheduled_events/EV1/invitees/IN1',
        ];

        $this->postJson('/form/book_demo/'.$submission->id.'/booked', $booking)->assertForbidden();
        $this->postJson($bookedUrl, ['event_uri' => 'https://evil.example/x'] + $booking)->assertStatus(422);
        $this->postJson($bookedUrl, $booking)->assertOk();

        $submission->refresh();
        $this->assertNotNull($submission->meeting_booked_at);
        $this->assertSame($booking['event_uri'], $submission->calendly_event_uri);

        // A repeated report changes nothing.
        $this->postJson($bookedUrl, ['event_uri' => 'https://api.calendly.com/scheduled_events/EV2'] + $booking)->assertOk();
        $this->assertSame($booking['event_uri'], $submission->fresh()->calendly_event_uri);
        Mail::assertNothingSent();
    }

    public function test_the_team_is_told_about_requests_and_bookings_when_an_address_is_set(): void
    {
        config(['services.calendly.url' => self::EVENT, 'prelaunch.demo_notify_email' => 'sales@resisquare.test']);

        $response = $this->demo(['first_name' => '<b>Dana</b>']);
        $this->postJson($response->json('calendly.booked_url'), [
            'event_uri' => 'https://api.calendly.com/scheduled_events/EV1',
            'invitee_uri' => 'https://api.calendly.com/scheduled_events/EV1/invitees/IN1',
        ])->assertOk();

        Mail::assertSent(TeamLeadMail::class, 2);
        Mail::assertSent(TeamLeadMail::class, function (TeamLeadMail $mail) {
            $mail->build();

            return $mail->hasTo('sales@resisquare.test')
                && str_starts_with($mail->subject, 'New demo request')
                && $mail->hasReplyTo('dana@example.com')
                && str_contains($mail->render(), '&lt;b&gt;Dana&lt;/b&gt;');
        });
        Mail::assertSent(TeamLeadMail::class, fn (TeamLeadMail $mail) => $mail->kind === 'demo_booked');
    }

    public function test_every_type_offered_on_the_pricing_form_is_accepted(): void
    {
        $html = (string) $this->get(route('pricing'))->getContent();
        preg_match('/<select name="user_role".*?<\/select>/s', $html, $select);
        preg_match_all('/<option value="([a-z_]+)"/', $select[0] ?? '', $options);
        $this->assertNotEmpty($options[1]);

        foreach (array_slice($options[1], 0, 4) as $role) {
            $this->demo(['user_role' => $role])->assertOk();
        }
    }

    public function test_the_register_interest_dialog_saves_full_name_and_property_count(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('Be first to hear when plans go live')
            ->assertSee('name="full_name"', false)
            ->assertSee('name="property_count"', false)
            ->assertSee('Register your interest');

        $this->post(route('form.submit', 'book_demo'), [
            'full_name' => '  Dana  Van Visitor ', 'email' => 'dana@example.com',
            'user_role' => 'landlord', 'property_count' => '4-10',
        ], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertOk();

        $submission = FormSubmission::query()->latest('id')->firstOrFail();
        $this->assertSame('Dana', $submission->first_name);
        $this->assertSame('Van Visitor', $submission->last_name);
        $this->assertSame('4-10', $submission->property_count);

        $this->demo(['property_count' => '7'])->assertStatus(422)->assertJsonValidationErrors('property_count');
        $this->post(route('form.submit', 'book_demo'), ['full_name' => ' ', 'email' => 'dana@example.com'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('first_name');
    }

    public function test_until_pricing_is_public_the_pricing_page_shows_no_prices_and_offers_early_access(): void
    {
        // Independent of pre-launch mode: the live site may run with sign-in open.
        config(['prelaunch.enabled' => false, 'prelaunch.pricing_public' => false]);

        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('Pricing launching soon')
            ->assertSee('Register for early access and be the first to see our introductory plans.')
            ->assertSee('Simple subscription pricing. Never a percentage of your rent.')
            ->assertSee('Be first to hear when plans go live')
            ->assertSee(route('form.submit', 'early_access'), false)
            ->assertSee('data-demo-open', false)
            ->assertSee('Rent Tracking')
            ->assertDontSee('Rent Tracking & Ledgers')
            ->assertDontSee('Start Free Trial')
            ->assertDontSee('/month')
            ->assertDontSee('£');
    }

    public function test_the_home_page_offers_early_access_in_place_of_a_trial(): void
    {
        config(['prelaunch.enabled' => true]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-early-access-open', false)
            ->assertSee('id="early-access-dialog"', false)
            ->assertSee('Be the first to try ResiSquare')
            ->assertSee('name="phone"', false)
            ->assertSee('name="message"', false)
            ->assertSee('<span>Location</span>', false)
            ->assertDontSee('<span>City</span>', false)
            ->assertDontSee('flat fee')
            ->assertDontSee('platform fee')
            ->assertDontSee('Portfolio reconciled')
            ->assertDontSee('published plans');
    }

    public function test_before_launch_the_home_page_has_no_sign_in_or_trial_links(): void
    {
        config(['prelaunch.enabled' => true]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('coming-soon-ribbon', false)
            ->assertDontSee('href="'.route('login').'"', false)
            ->assertDontSee('href="'.route('register').'"', false)
            ->assertDontSee('Start free trial');
    }

    public function test_after_launch_the_home_page_offers_sign_in_and_a_free_trial_without_early_access(): void
    {
        config(['prelaunch.enabled' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('coming-soon-ribbon', false)
            ->assertDontSee('data-early-access-open', false)
            ->assertDontSee('id="early-access-dialog"', false)
            ->assertDontSee('early-access.js', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('Start free trial')
            ->assertSee('Start your free trial or book a walkthrough of ResiSquare.')
            ->assertSee('data-demo-open', false);
    }

    public function test_the_public_pricing_page_says_a_card_is_added_at_sign_up(): void
    {
        config(['prelaunch.enabled' => false, 'prelaunch.pricing_public' => true]);

        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('You add a card securely with Stripe when you sign up')
            ->assertDontSee('No card details required');
    }

    public function test_early_access_saves_one_lead_per_email_and_updates_it_on_a_second_registration(): void
    {
        $email = 'lead-'.uniqid().'@example.com';

        $this->earlyAccess(['email' => $email, 'property_count' => '1-3'])
            ->assertOk()
            ->assertJsonPath('message', \App\Http\Controllers\Frontend\FormController::EARLY_ACCESS_THANKS);
        $this->earlyAccess(['email' => strtoupper($email), 'user_role' => 'letting_agent', 'message' => 'About 40 flats.'])->assertOk();

        $leads = FormSubmission::query()->where('form_type', 'early_access')->where('email', $email)->get();
        $this->assertCount(1, $leads);
        $this->assertSame('letting_agent', $leads[0]->user_role);
        $this->assertSame('About 40 flats.', $leads[0]->message);
        $this->assertSame('Dana', $leads[0]->first_name);
        $this->assertSame('Van Visitor', $leads[0]->last_name);
    }

    public function test_early_access_checks_the_required_fields_and_choices(): void
    {
        // Ten posts in a row: more than the public-form rate limit allows one visitor.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $this->earlyAccess(['full_name' => '', 'email' => 'not-an-email', 'user_role' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['first_name', 'email', 'user_role']);
        $this->earlyAccess(['user_role' => 'contractor'])->assertStatus(422)->assertJsonValidationErrors('user_role');
        $this->earlyAccess(['property_count' => '2-5'])->assertStatus(422)->assertJsonValidationErrors('property_count');
        $this->earlyAccess(['message' => str_repeat('a', 2001)])->assertStatus(422)->assertJsonValidationErrors('message');

        foreach (array_keys(FormSubmission::ROLES) as $role) {
            $this->earlyAccess(['user_role' => $role])->assertOk();
        }
    }

    public function test_without_javascript_the_pricing_form_returns_to_the_page_with_the_thank_you(): void
    {
        config(['prelaunch.pricing_public' => false]);
        $email = 'plain-'.uniqid().'@example.com';

        $this->from(route('pricing'))
            ->post(route('form.submit', 'early_access'), ['full_name' => 'Sam Plain', 'email' => $email, 'user_role' => 'landlord'])
            ->assertRedirect(route('pricing').'#early-access')
            ->assertSessionHas('early_access_success');

        $this->get(route('pricing'))->assertSee('your interest has been registered');
        $this->assertTrue(FormSubmission::query()->where('form_type', 'early_access')->where('email', $email)->exists());
    }

    public function test_the_team_is_told_about_early_access_registrations_when_an_address_is_set(): void
    {
        config(['prelaunch.demo_notify_email' => 'sales@resisquare.test']);

        $this->earlyAccess(['message' => '<script>x</script>'])->assertOk();

        Mail::assertSent(TeamLeadMail::class, function (TeamLeadMail $mail) {
            $mail->build();
            $html = $mail->render();

            return $mail->hasTo('sales@resisquare.test')
                && str_starts_with($mail->subject, 'New early access registration')
                && str_contains($html, 'Short-stay host')
                && str_contains($html, '&lt;script&gt;')
                && ! str_contains($html, '<script>x');
        });

        $this->earlyAccess(['message' => 'Again'])->assertOk();
        Mail::assertSent(TeamLeadMail::class, fn (TeamLeadMail $mail) => $mail->kind === 'early_access_updated');
    }

    private function earlyAccess(array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('form.submit', 'early_access'), $data + [
            'full_name' => 'Dana Van Visitor', 'email' => 'dana-early@example.com', 'user_role' => 'short_stay_host',
        ], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    private function demo(array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('form.submit', 'book_demo'), $data + [
            'first_name' => 'Dana', 'last_name' => 'Visitor', 'email' => 'dana@example.com',
            'phone' => '07000000000', 'user_role' => 'landlord',
        ], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => $role.' Early',
            'email' => 'early-'.uniqid().'@resisquare.test',
            'password' => bcrypt('Password123!'),
            'status' => 1,
        ]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }
}
