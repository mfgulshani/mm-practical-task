<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\PoolChangeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MinerPoolAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGINAL_POOL = 'stratum+tcp://pool.example.com:3333';

    private const NEW_POOL = 'stratum+ssl://eu.pool.example.org:4444';

    #[Test]
    public function a_user_cannot_change_the_pool_of_another_users_miner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => self::ORIGINAL_POOL]);

        $this->actingAs($attacker)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://attacker-pool.evil:3333'])
            ->assertForbidden();

        $this->assertSame(self::ORIGINAL_POOL, $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_logs', 0);
    }

    #[Test]
    public function the_ownership_check_runs_before_validation_so_attackers_learn_nothing(): void
    {
        $miner = Miner::factory()->create();

        // Invalid payload from a non-owner: still 403, not a 422 that would confirm the miner exists.
        $this->actingAs(User::factory()->create())
            ->patch(route('miners.pool.update', $miner), ['pool_url' => 'not-a-url'])
            ->assertForbidden();
    }

    #[Test]
    public function a_user_cannot_view_another_users_miner(): void
    {
        $miner = Miner::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('miners.show', $miner))
            ->assertForbidden();
    }

    #[Test]
    public function the_miner_list_only_contains_the_users_own_miners(): void
    {
        $me = User::factory()->create();
        Miner::factory()->for($me)->create(['name' => 'My Rig']);
        Miner::factory()->create(['name' => 'Someone Elses Rig']);

        $this->actingAs($me)
            ->get(route('miners.index'))
            ->assertOk()
            ->assertSee('My Rig')
            ->assertDontSee('Someone Elses Rig');
    }

    #[Test]
    public function guests_are_redirected_to_login(): void
    {
        $miner = Miner::factory()->create();

        $this->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL])
            ->assertRedirect(route('login'));

        $this->assertSame(self::ORIGINAL_POOL, $miner->fresh()->pool_url);
    }

    #[Test]
    public function a_user_can_add_a_miner_and_cannot_assign_it_to_someone_else(): void
    {
        $me = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($me)->post(route('miners.store'), [
            'name' => 'Antminer S21',
            'ip_address' => '10.0.0.21',
            'pool_url' => self::ORIGINAL_POOL,
            'worker_name' => 'rig.21',
            'user_id' => $victim->id, // mass-assignment attempt
        ])->assertRedirect();

        $miner = Miner::sole();
        $this->assertSame($me->id, $miner->user_id);
        $this->assertSame('10.0.0.21', $miner->ip_address);
    }

    #[Test]
    public function the_owner_can_change_the_pool_and_the_change_is_audited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => self::ORIGINAL_POOL]);

        $this->travelTo(now()->startOfSecond());

        $this->actingAs($owner)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->patch(route('miners.pool.update', $miner), [
                'pool_url' => self::NEW_POOL,
                'name' => 'renamed',      // only pool_url may change via this endpoint
            ])
            ->assertRedirect(route('miners.show', $miner))
            ->assertSessionHasNoErrors();

        $miner->refresh();
        $this->assertSame(self::NEW_POOL, $miner->pool_url);
        $this->assertNotSame('renamed', $miner->name);

        $log = PoolChangeLog::sole();
        $this->assertSame($miner->id, $log->miner_id);
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame(self::ORIGINAL_POOL, $log->old_pool_url);
        $this->assertSame(self::NEW_POOL, $log->new_pool_url);
        $this->assertSame('203.0.113.7', $log->ip_address);
        $this->assertTrue($log->created_at->equalTo(now()));
    }

    #[Test]
    public function every_change_gets_its_own_audit_entry_and_no_op_changes_are_not_logged(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => self::ORIGINAL_POOL]);

        $this->actingAs($owner);
        $this->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL]);
        $this->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL]); // unchanged
        $this->patch(route('miners.pool.update', $miner), ['pool_url' => self::ORIGINAL_POOL]);

        $this->assertSame(
            [[self::ORIGINAL_POOL, self::NEW_POOL], [self::NEW_POOL, self::ORIGINAL_POOL]],
            PoolChangeLog::orderBy('id')->get()->map(fn ($l) => [$l->old_pool_url, $l->new_pool_url])->all(),
        );
    }

    #[Test]
    public function audit_entries_cannot_be_modified_or_deleted(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();
        $this->actingAs($owner)->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL]);

        $log = PoolChangeLog::sole();

        try {
            $log->update(['new_pool_url' => 'stratum+tcp://forged.example.com:1']);
            $this->fail('Audit log update should have thrown.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public static function invalidPoolUrls(): array
    {
        return [
            'http scheme' => ['http://pool.example.com:3333'],
            'https scheme' => ['https://pool.example.com:3333'],
            'unknown stratum transport' => ['stratum+udp://pool.example.com:3333'],
            'uppercase/odd scheme' => ['STRATUM+TCP://pool.example.com:3333'],
            'missing port' => ['stratum+tcp://pool.example.com'],
            'port out of range' => ['stratum+tcp://pool.example.com:70000'],
            'no host' => ['stratum+tcp://:3333'],
            'credentials in url' => ['stratum+tcp://user:pass@pool.example.com:3333'],
            'query string' => ['stratum+tcp://pool.example.com:3333?x=1'],
            'path' => ['stratum+tcp://pool.example.com:3333/evil'],
            'javascript' => ['javascript:alert(1)'],
            'whitespace inside' => ['stratum+tcp://pool example.com:3333'],
            'newline injection' => ["stratum+tcp://pool.example.com:3333\nX-Injected: 1"],
            'single label host' => ['stratum+tcp://localhost:3333'],
            'empty' => [''],
            'too long' => ['stratum+tcp://'.str_repeat('a', 250).'.com:3333'],
        ];
    }

    #[Test]
    #[DataProvider('invalidPoolUrls')]
    public function invalid_pool_urls_are_rejected_and_nothing_is_logged(string $url): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => self::ORIGINAL_POOL]);

        $this->actingAs($owner)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => $url])
            ->assertSessionHasErrors('pool_url');

        $this->assertSame(self::ORIGINAL_POOL, $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_logs', 0);
    }

    public static function validPoolUrls(): array
    {
        return [
            ['stratum+tcp://btc.example.com:3333'],
            ['stratum+ssl://btc.example.com:443'],
            ['stratum+tcp://192.168.1.10:3333'],
            ['stratum+ssl://[2001:db8::1]:4444'],
            ['  stratum+tcp://padded.example.com:3333  '], // trimmed before validation
        ];
    }

    #[Test]
    #[DataProvider('validPoolUrls')]
    public function valid_stratum_urls_are_accepted(string $url): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();

        $this->actingAs($owner)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => $url])
            ->assertSessionHasNoErrors();

        $this->assertSame(trim($url), $miner->fresh()->pool_url);
    }

    #[Test]
    public function the_pool_endpoint_is_rate_limited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();
        $this->actingAs($owner);

        for ($i = 1; $i <= 10; $i++) {
            $this->patch(route('miners.pool.update', $miner), ['pool_url' => "stratum+tcp://pool{$i}.example.com:3333"])
                ->assertRedirect();
        }

        $this->patch(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://pool11.example.com:3333'])
            ->assertTooManyRequests();

        $this->assertSame('stratum+tcp://pool10.example.com:3333', $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_logs', 10);
    }
}
