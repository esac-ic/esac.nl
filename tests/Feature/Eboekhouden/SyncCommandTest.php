<?php

namespace Tests\Feature\Eboekhouden;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\CustomClasses\Eboekhouden\SyncResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use TestCase;

class SyncCommandTest extends TestCase
{
    use RefreshDatabase;

    private array $synced = [];

    private function users(): array
    {
        return User::withoutEvents(fn () => [
            'active' => User::factory()->member()->create(),
            'linked' => User::factory()->member()->create(['eboekhouden_id' => 42]),
            'pending' => User::factory()->pending()->create(),
            'old' => User::factory()->member()->create(['lid_af' => now()->subMonth()]),
        ]);
    }

    /** @param callable(User): SyncResult $result */
    private function mockFacade(?callable $result = null): void
    {
        $this->mock(EboekhoudenFacade::class, function (MockInterface $mock) use ($result) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('syncAndRecord')->andReturnUsing(function (User $user, bool $dryRun) use ($result) {
                $this->synced[$user->id] = $dryRun;
                return $result ? $result($user) : new SyncResult('update');
            });
        });
    }

    public function test_only_shows_what_would_happen_by_default()
    {
        $users = $this->users();
        $this->mockFacade(fn (User $user) => new SyncResult($user->eboekhouden_id ? 'update' : 'create'));

        $this->artisan('eboekhouden:sync')
            ->expectsOutputToContain('Would sync 2 active members: 1 create, 1 update')
            ->expectsOutputToContain('Nothing was changed')
            ->assertSuccessful();

        // only active members, all as a dry run
        $this->assertSame([$users['active']->id => true, $users['linked']->id => true], $this->synced);
    }

    public function test_a_dry_run_shows_which_relation_would_be_linked()
    {
        $users = $this->users();
        $this->mockFacade(fn (User $user) => $user->is($users['active'])
            ? new SyncResult('link', ['id' => 77, 'code' => 'DEB0012', 'name' => 'P. Jansen', 'emailAddress' => 'piet@example.org'])
            : new SyncResult('unchanged', ['id' => 42]));

        $this->artisan('eboekhouden:sync')
            ->expectsOutputToContain('-> relation DEB0012 "P. Jansen" <piet@example.org> (id 77)')
            ->assertSuccessful();
    }

    public function test_apply_makes_the_changes()
    {
        $users = $this->users();
        $this->mockFacade();

        $this->artisan('eboekhouden:sync', ['--apply' => true])->assertSuccessful();

        $this->assertSame([$users['active']->id => false, $users['linked']->id => false], $this->synced);
    }

    public function test_the_nightly_run_only_updates_linked_members()
    {
        $users = $this->users();
        $this->mockFacade();

        $this->artisan('eboekhouden:sync', ['--apply' => true, '--only-linked' => true])->assertSuccessful();

        $this->assertSame([$users['linked']->id], array_keys($this->synced));
    }

    public function test_an_error_for_one_member_does_not_stop_the_others()
    {
        $users = $this->users();
        $this->mockFacade(fn (User $user) => $user->is($users['active']) ? SyncResult::failed('Iban is invalid') : new SyncResult('update'));

        $this->artisan('eboekhouden:sync', ['--apply' => true])
            ->expectsOutputToContain('Iban is invalid')
            ->expectsOutputToContain('1 error, 1 update')
            ->assertFailed();

        $this->assertCount(2, $this->synced);
    }

    public function test_needs_an_api_token()
    {
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('isConfigured')->andReturn(false));

        $this->artisan('eboekhouden:sync')->assertFailed();
    }
}
