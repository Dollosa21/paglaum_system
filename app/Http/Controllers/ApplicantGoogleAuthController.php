<?php

namespace App\Http\Controllers;

use App\Models\ApplicantAccount;
use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;

class ApplicantGoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        if (! $this->googleIsConfigured()) {
            return $this->returnToPortal('not_configured');
        }

        return Socialite::driver('google')
            ->scopes(['openid', 'email', 'profile'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->query('error')) {
            return $this->returnToPortal('cancelled');
        }

        if (! $this->googleIsConfigured()) {
            return $this->returnToPortal('not_configured');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return $this->returnToPortal('session_expired');
        } catch (IdentityProviderException|GuzzleException) {
            return $this->returnToPortal('provider_error');
        }

        $googleId = trim((string) $googleUser->getId());
        $email = mb_strtolower(trim((string) $googleUser->getEmail()));
        $rawProfile = $googleUser->getRaw();
        $emailIsVerified = filter_var(
            $rawProfile['email_verified'] ?? $rawProfile['verified_email'] ?? false,
            FILTER_VALIDATE_BOOLEAN,
        );

        if ($googleId === '' || $email === '' || ! $emailIsVerified) {
            return $this->returnToPortal('unverified_email');
        }

        $account = ApplicantAccount::query()->where('google_id', $googleId)->first();

        if (! $account) {
            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                return $this->returnToPortal('reserved_email');
            }

            $account = ApplicantAccount::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($account && ! $account->is_active) {
                return $this->returnToPortal('inactive_account');
            }

            if ($account && $account->google_id !== null && $account->google_id !== $googleId) {
                return $this->returnToPortal('account_linked');
            }

            if (! $account) {
                $name = trim((string) $googleUser->getName());
                $account = ApplicantAccount::create([
                    'name' => $name !== '' ? $name : Str::before($email, '@'),
                    'email' => $email,
                    'password' => Str::random(64),
                    'is_active' => true,
                ]);
            }

            $account->forceFill([
                'google_id' => $googleId,
                'email_verified_at' => $account->email_verified_at ?? now(),
            ])->save();
        }

        if (! $account->is_active) {
            return $this->returnToPortal('inactive_account');
        }

        Auth::guard('applicant')->login($account);
        $request->session()->regenerate();

        return redirect()->route('applicant.portal');
    }

    private function googleIsConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    private function returnToPortal(string $error): RedirectResponse
    {
        return redirect()->route('applicant.portal', ['google_error' => $error]);
    }
}
