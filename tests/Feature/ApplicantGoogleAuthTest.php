<?php

namespace Tests\Feature;

use App\Models\ApplicantAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class ApplicantGoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost/auth/applicant/google/callback',
        ]);
    }

    public function test_verified_google_user_can_create_and_sign_into_an_applicant_account(): void
    {
        $this->mockGoogleUser($this->googleUser());

        $this->get(route('applicant.google.callback'))
            ->assertRedirect(route('applicant.portal'));

        $account = ApplicantAccount::query()->where('email', 'applicant@example.com')->firstOrFail();
        $this->assertSame('google-user-1', $account->google_id);
        $this->assertSame('A Test Applicant', $account->name);
        $this->assertNotNull($account->email_verified_at);
        $this->assertTrue($account->is_active);
        $this->assertAuthenticatedAs($account, 'applicant');
    }

    public function test_verified_google_email_links_an_existing_applicant_account(): void
    {
        $account = ApplicantAccount::create([
            'name' => 'Existing Applicant',
            'email' => 'applicant@example.com',
            'password' => 'existing-password',
            'is_active' => true,
        ]);
        $originalPasswordHash = $account->password;
        $this->mockGoogleUser($this->googleUser());

        $this->get(route('applicant.google.callback'))
            ->assertRedirect(route('applicant.portal'));

        $this->assertSame('google-user-1', $account->fresh()->google_id);
        $this->assertSame($originalPasswordHash, $account->fresh()->password);
        $this->assertAuthenticatedAs($account, 'applicant');
    }

    public function test_unverified_google_email_is_rejected(): void
    {
        $this->mockGoogleUser($this->googleUser(['email_verified' => false]));

        $this->get(route('applicant.google.callback'))
            ->assertRedirect(route('applicant.portal', ['google_error' => 'unverified_email']));

        $this->assertDatabaseMissing('applicant_accounts', ['email' => 'applicant@example.com']);
        $this->assertGuest('applicant');
    }

    public function test_google_sign_in_cannot_create_an_applicant_for_a_staff_or_admin_email(): void
    {
        User::factory()->create([
            'email' => 'applicant@example.com',
            'role' => 'administrator',
            'is_active' => true,
        ]);
        $this->mockGoogleUser($this->googleUser());

        $this->get(route('applicant.google.callback'))
            ->assertRedirect(route('applicant.portal', ['google_error' => 'reserved_email']));

        $this->assertDatabaseMissing('applicant_accounts', ['email' => 'applicant@example.com']);
        $this->assertGuest('applicant');
    }

    public function test_google_sign_in_does_not_link_or_authenticate_an_inactive_applicant(): void
    {
        $account = ApplicantAccount::create([
            'name' => 'Inactive Applicant',
            'email' => 'applicant@example.com',
            'password' => 'existing-password',
            'is_active' => false,
        ]);
        $this->mockGoogleUser($this->googleUser());

        $this->get(route('applicant.google.callback'))
            ->assertRedirect(route('applicant.portal', ['google_error' => 'inactive_account']));

        $this->assertNull($account->fresh()->google_id);
        $this->assertGuest('applicant');
    }

    public function test_google_button_is_hidden_until_credentials_are_configured(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get(route('applicant.portal'))->assertDontSee('data-google-auth');
        $this->get(route('applicant.google.redirect'))
            ->assertRedirect(route('applicant.portal', ['google_error' => 'not_configured']));
    }

    public function test_google_button_appears_below_the_applicant_login_fields(): void
    {
        $html = $this->get(route('applicant.portal'))
            ->assertOk()
            ->getContent();

        $signInButton = strpos($html, 'class="button button-primary" type="submit">Sign in</button>');
        $divider = strpos($html, '<div class="auth-divider"><span>or</span></div>');
        $googleButton = strpos($html, 'data-google-auth');

        $this->assertNotFalse($signInButton);
        $this->assertNotFalse($divider);
        $this->assertNotFalse($googleButton);
        $this->assertLessThan($divider, $signInButton);
        $this->assertLessThan($googleButton, $divider);
    }

    private function googleUser(array $attributes = []): GoogleUser
    {
        return GoogleUser::fake(array_merge([
            'id' => 'google-user-1',
            'name' => 'A Test Applicant',
            'email' => 'applicant@example.com',
            'email_verified' => true,
        ], $attributes));
    }

    private function mockGoogleUser(GoogleUser $googleUser): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
    }
}
