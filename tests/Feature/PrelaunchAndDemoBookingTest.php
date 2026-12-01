<?php

namespace Tests\Feature;

use App\Mail\MailManager;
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

        Mail::assertSent(MailManager::class, 2);
        Mail::assertSent(MailManager::class, fn (MailManager $mail) => $mail->hasTo('sales@resisquare.test')
            && str_starts_with($mail->array['subject'], 'New demo request')
            && str_contains($mail->array['content'], '&lt;b&gt;Dana&lt;/b&gt;')
            && $mail->array['reply_to'] === 'dana@example.com');
        Mail::assertSent(MailManager::class, fn (MailManager $mail) => str_starts_with($mail->array['subject'], 'Demo meeting booked'));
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
            'user_role' => 'landlord', 'property_count' => '6-10',
        ], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertOk();

        $submission = FormSubmission::query()->latest('id')->firstOrFail();
        $this->assertSame('Dana', $submission->first_name);
        $this->assertSame('Van Visitor', $submission->last_name);
        $this->assertSame('6-10', $submission->property_count);

        $this->demo(['property_count' => '7'])->assertStatus(422)->assertJsonValidationErrors('property_count');
        $this->post(route('form.submit', 'book_demo'), ['full_name' => ' ', 'email' => 'dana@example.com'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('first_name');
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
