<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class PagesRenderTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guest_pages_render(): void
    {
        $this->get('/login')->assertOk()->assertSee('Log in');
        $this->get('/register')->assertOk()->assertSee('Create an account');
    }

    #[Test]
    public function authenticated_pages_render(): void
    {
        $user = User::factory()->create();
        $miner = Miner::factory()->for($user)->create();
        $this->actingAs($user);
        $this->patch(route('miners.pool.update', $miner), ['pool_url' => 'stratum+ssl://new.example.com:443']);

        $this->get(route('miners.index'))->assertOk()->assertSee($miner->name);
        $this->get(route('miners.create'))->assertOk();
        $this->get(route('miners.show', $miner))->assertOk()->assertSee('stratum+ssl://new.example.com:443');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Profile picture');
    }

    #[Test]
    public function the_two_factor_page_renders_in_every_state(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('profile.two-factor'))->assertOk()->assertSee('Enable two-factor authentication');

        $this->post(route('two-factor.enable'));
        $this->get(route('profile.two-factor'))->assertOk()->assertSee('<svg', false)->assertSee('Setup key');

        $secret = decrypt($user->fresh()->two_factor_secret);
        $this->post(route('two-factor.confirm'), ['code' => (new Google2FA)->getCurrentOtp($secret)]);
        $this->get(route('profile.two-factor'))->assertOk()->assertSee('Recovery codes');
    }
}
