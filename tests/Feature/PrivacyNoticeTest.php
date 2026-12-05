<?php

namespace Tests\Feature;

use Tests\TestCase;

class PrivacyNoticeTest extends TestCase
{
    public function test_privacy_notice_is_public_and_describes_google_sign_in_and_application_data(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Google sign-in')
            ->assertSee('does not request access to your Gmail')
            ->assertSee('household size and income')
            ->assertSee('Some application details are encrypted by the application before storage');
    }

    public function test_applicant_portal_links_to_the_privacy_notice(): void
    {
        $this->get('/applicant')
            ->assertOk()
            ->assertSee(route('privacy'));
    }
}
