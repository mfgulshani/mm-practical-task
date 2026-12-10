<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_user_can_register_and_is_logged_in(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Satoshi',
            'email' => 'satoshi@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertRedirect('/miners');

        $this->assertAuthenticated();
    }

    #[Test]
    public function a_user_without_2fa_logs_in_with_just_a_password(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/miners');

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_user_with_2fa_must_pass_the_totp_challenge(): void
    {
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $user = User::factory()->withTwoFactor($secret)->create();

        // Correct password alone is not enough.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        // Wrong code is refused.
        $this->post(route('two-factor.login.store'), ['code' => '000000'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        // Valid TOTP code completes the login.
        $this->post(route('two-factor.login.store'), ['code' => $google2fa->getCurrentOtp($secret)])
            ->assertRedirect('/miners');
        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_user_can_enable_and_confirm_2fa(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('two-factor.enable'))
            ->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication()); // not until confirmed

        $secret = decrypt($user->two_factor_secret);
        $this->post(route('two-factor.confirm'), ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    #[Test]
    public function managing_2fa_requires_a_recent_password_confirmation(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile.two-factor'))
            ->assertRedirect(route('password.confirm'));
    }
}
