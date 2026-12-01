<?php

namespace Tests\Feature\Eboekhouden;

use App\CustomClasses\MailList\MailListFacade;
use App\Models\User;
use App\Models\UserEventLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use TestCase;

/** New members are synced on approval, members who leave are only deactivated when the treasurer says so. */
class TreasurerPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private ?array $sessionError = null;
    /** @var array<int, array> relations "in e-Boekhouden" */
    private array $relations = [];

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('eboekhouden.url', 'https://api.e-boekhouden.test');
        Config::set('eboekhouden.api_token', 'test-token');
        $this->admin = User::withoutEvents(fn () => User::factory()->member()->create());
        $this->admin->roles()->attach(Config::get('constants.Administrator'));
        // the mail lists of member types are updated by other listeners, not part of this test
        $this->mock(MailListFacade::class)->shouldIgnoreMissing();

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/v1/session') {
                return $this->sessionError
                    ? Http::response($this->sessionError, 400)
                    : Http::response(['token' => 'session-token', 'expiresIn' => 3600]);
            }
            if ($request->method() === 'GET' && $path === '/v1/relation') {
                // like the real API: exact but case-insensitive filters, items only have id, type and code
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $items = collect($this->relations)->filter(fn ($r) => isset($query['code'])
                    ? strcasecmp($r['code'] ?? '', $query['code']) === 0
                    : strcasecmp($r['emailAddress'] ?? '', $query['email'] ?? "\0") === 0)->values();
                return Http::response(['items' => $items->map(fn ($r) => ['id' => $r['id'], 'type' => $r['type'] ?? 'P', 'code' => $r['code']])->all(), 'count' => $items->count()]);
            }
            if ($request->method() === 'POST' && $path === '/v1/relation') {
                $id = 900 + count($this->relations);
                $this->relations[$id] = ['id' => $id] + $request->data();
                return Http::response(['id' => $id, 'code' => $request['code']], 201);
            }
            if (preg_match('#^/v1/relation/(\d+)$#', $path, $m) && isset($this->relations[$m[1]])) {
                if ($request->method() === 'PATCH') {
                    // like the real API: fields left out are kept, the response is 204 without a body
                    $this->relations[$m[1]] = array_merge($this->relations[$m[1]], $request->data());
                    return Http::response('', 204);
                }
                return Http::response($this->relations[$m[1]]);
            }
            return Http::response(['message' => 'not found'], 404);
        });
    }

    private function leaver(string $name): User
    {
        $id = 700 + count($this->relations);
        $this->relations[$id] = ['id' => $id, 'code' => "lid_$id", 'name' => $name, 'inactive' => false, 'termOfPayment' => 30];
        return User::withoutEvents(fn () => User::factory()->member()->create([
            'firstname' => $name, 'lid_af' => now()->subWeek(), 'eboekhouden_id' => $id,
        ]));
    }

    public function test_an_approved_member_gets_a_relation()
    {
        $user = User::withoutEvents(fn () => User::factory()->pending()->create());

        $user->approveAsPendingMember();

        $user->refresh();
        $this->assertNotNull($user->eboekhouden_id);
        $this->assertSame("lid_{$user->id}", $this->relations[$user->eboekhouden_id]['code']);
    }

    public function test_leaving_does_not_deactivate_by_itself()
    {
        $user = User::withoutEvents(fn () => User::factory()->member()->create());
        $user->approveAsPendingMember();
        $relationId = $user->fresh()->eboekhouden_id;

        $this->actingAs($this->admin);
        $user->fresh()->removeAsActiveMember();

        $this->assertArrayNotHasKey('inactive', $this->relations[$relationId]);
        $this->assertNull($user->fresh()->eboekhouden_deactivated_at);
    }

    public function test_the_page_lists_leavers_and_unsynced_members()
    {
        $this->leaver('Leaver');
        User::withoutEvents(fn () => User::factory()->member()->create(['firstname' => 'Unsynced']));

        $this->actingAs($this->admin)->get(route('eboekhouden.index'))
            ->assertOk()
            ->assertSee('Not in e-Boekhouden or sync failed (2)') // Unsynced, and the admin of this test
            ->assertSee('Normally empty')
            ->assertSee('Left, still active in e-Boekhouden (1)')
            ->assertSee('Leaver')
            ->assertSee('Unsynced');
    }

    public function test_an_expired_api_token_is_shown_at_the_top()
    {
        $this->sessionError = ['lockoutMinutes' => null, 'type' => 'security', 'code' => 'API_SESSION_004', 'title' => 'Access token has expired.', 'status' => 400];

        $this->actingAs($this->admin)->get(route('eboekhouden.index'))
            ->assertOk()
            ->assertSee('The e-Boekhouden API token has expired');
    }

    public function test_an_invalid_api_token_is_shown_at_the_top()
    {
        $this->sessionError = ['lockoutMinutes' => null, 'type' => 'security', 'code' => 'API_SESSION_005', 'title' => 'Access token is invalid.', 'status' => 400];

        $this->actingAs($this->admin)->get(route('eboekhouden.index'))
            ->assertOk()
            ->assertSee('The e-Boekhouden API token is invalid');
    }

    public function test_no_warning_when_the_connection_works()
    {
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))
            ->assertOk()
            ->assertDontSee('API token')
            ->assertDontSee('refused the connection');
    }

    private function connectionChecks(): int
    {
        return collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), '/v1/relation?limit=1'))->count();
    }

    public function test_the_connection_is_checked_at_most_once_a_minute()
    {
        // the page must not wait for e-Boekhouden on every load (slow when e-Boekhouden is slow or unreachable)
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))->assertOk();
        $this->assertSame(1, $this->connectionChecks());

        $this->travel(61)->seconds();
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))->assertOk();
        $this->assertSame(2, $this->connectionChecks());
    }

    public function test_a_warning_goes_away_after_a_successful_sync()
    {
        $this->sessionError = ['lockoutMinutes' => null, 'type' => 'security', 'code' => 'API_SESSION_005', 'title' => 'Access token is invalid.', 'status' => 400];
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))->assertSee('The e-Boekhouden API token is invalid');

        // the token is fixed: a sync works, the page doesn't keep showing the old warning
        $this->sessionError = null;
        $this->actingAs($this->admin)->post(route('eboekhouden.sync', $this->admin));
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))->assertDontSee('API token');
    }

    public function test_a_warning_is_checked_again_after_15_seconds()
    {
        $this->sessionError = ['lockoutMinutes' => null, 'type' => 'security', 'code' => 'API_SESSION_005', 'title' => 'Access token is invalid.', 'status' => 400];
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))->assertSee('The e-Boekhouden API token is invalid');

        $this->sessionError = null;
        $this->travel(16)->seconds();
        $this->actingAs($this->admin)->get(route('eboekhouden.index'))->assertDontSee('API token');
    }

    public function test_the_failed_syncs_list_says_when_all_is_well()
    {
        $synced = User::withoutEvents(fn () => User::factory()->member()->create(['eboekhouden_id' => 42]));

        $this->actingAs($this->admin)->get(route('eboekhouden.index'))
            ->assertOk()
            ->assertSee('Not in e-Boekhouden or sync failed (1)') // the admin of this test has no relation
            ->assertSee($this->admin->getName());

        User::withoutEvents(fn () => $this->admin->forceFill(['eboekhouden_id' => 43])->save());
        $this->actingAs($this->admin->fresh())->get(route('eboekhouden.index'))
            ->assertSee('Not in e-Boekhouden or sync failed (0)')
            ->assertSee('Empty, as it should be: all 2 active members are in e-Boekhouden.');
    }

    public function test_only_administrators_can_open_the_page()
    {
        $member = User::withoutEvents(fn () => User::factory()->member()->create());

        $this->actingAs($member)->get(route('eboekhouden.index'))->assertForbidden();
        $this->actingAs($member)->post(route('eboekhouden.deactivate'), ['users' => [1], 'confirm' => 1])->assertForbidden();
    }

    public function test_deactivating_needs_the_number_of_selected_members()
    {
        $a = $this->leaver('A');
        $b = $this->leaver('B');

        $this->actingAs($this->admin)->post(route('eboekhouden.deactivate'), ['users' => [$a->id, $b->id], 'confirm' => 1])
            ->assertSessionHas('error');

        $this->assertFalse($this->relations[$a->eboekhouden_id]['inactive']);
        $this->assertNull($a->fresh()->eboekhouden_deactivated_at);
    }

    public function test_deactivating_keeps_the_relation_and_logs_who_did_it()
    {
        $a = $this->leaver('A');
        $b = $this->leaver('B');

        $this->actingAs($this->admin)->post(route('eboekhouden.deactivate'), ['users' => [$a->id, $b->id], 'confirm' => 2])
            ->assertSessionHas('message');

        foreach ([$a, $b] as $user) {
            $relation = $this->relations[$user->eboekhouden_id];
            $this->assertTrue($relation['inactive']);
            $this->assertSame(30, $relation['termOfPayment']);
            $this->assertNotNull($user->fresh()->eboekhouden_deactivated_at);
        }
        $log = UserEventLogEntry::where('event_type', 'EboekhoudenRelationDeactivated')->get();
        $this->assertCount(2, $log);
        $this->assertStringContainsString('by ' . $this->admin->getName(), $log->first()->event_details);
    }

    public function test_active_members_are_never_deactivated()
    {
        $member = User::withoutEvents(fn () => User::factory()->member()->create(['eboekhouden_id' => 1]));

        $this->actingAs($this->admin)->post(route('eboekhouden.deactivate'), ['users' => [$member->id], 'confirm' => 1])
            ->assertSessionHas('error');

        $this->assertNull($member->fresh()->eboekhouden_deactivated_at);
    }

    public function test_a_deactivation_can_be_undone()
    {
        $user = $this->leaver('A');
        $this->actingAs($this->admin)->post(route('eboekhouden.deactivate'), ['users' => [$user->id], 'confirm' => 1]);

        $this->actingAs($this->admin)->post(route('eboekhouden.reactivate', $user))->assertSessionHas('message');

        $this->assertFalse($this->relations[$user->eboekhouden_id]['inactive']);
        $this->assertNull($user->fresh()->eboekhouden_deactivated_at);
    }

    public function test_a_returning_member_is_reactivated()
    {
        $user = $this->leaver('A');
        $this->actingAs($this->admin)->post(route('eboekhouden.deactivate'), ['users' => [$user->id], 'confirm' => 1]);

        $user->fresh()->makeActiveMember();

        $this->assertFalse($this->relations[$user->eboekhouden_id]['inactive']);
        $this->assertNull($user->fresh()->eboekhouden_deactivated_at);
    }

    public function test_the_dry_run_of_the_sync_command_shows_a_reactivation_next_to_an_update()
    {
        $user = $this->leaver('A');
        $this->relations[$user->eboekhouden_id]['inactive'] = true;
        User::withoutEvents(fn () => $user->forceFill(['lid_af' => null, 'eboekhouden_deactivated_at' => now()->subDay()])->save());

        $this->artisan('eboekhouden:sync')
            ->expectsOutputToContain(', would be made active again')
            ->expectsOutputToContain('(1 would also be made active again)')
            ->assertSuccessful();
        $this->assertTrue($this->relations[$user->eboekhouden_id]['inactive']);
        $this->assertNotNull($user->fresh()->eboekhouden_deactivated_at);

        $this->artisan('eboekhouden:sync', ['--apply' => true])
            ->expectsOutputToContain(', made active again')
            ->expectsOutputToContain('(1 also made active again)')
            ->assertSuccessful();
        $this->assertFalse($this->relations[$user->eboekhouden_id]['inactive']);
        $this->assertNull($user->fresh()->eboekhouden_deactivated_at);
    }

    public function test_a_reactivation_without_other_changes_is_shown_as_reactivate()
    {
        $user = $this->leaver('A');
        User::withoutEvents(fn () => $user->forceFill(['lid_af' => null])->save());
        $this->artisan('eboekhouden:sync', ['--apply' => true, '--user' => [$user->id]])->assertSuccessful();
        $this->relations[$user->eboekhouden_id]['inactive'] = true;
        User::withoutEvents(fn () => $user->forceFill(['eboekhouden_deactivated_at' => now()->subDay()])->save());

        $this->artisan('eboekhouden:sync', ['--user' => [$user->id]])
            ->expectsOutputToContain(sprintf('reactivate %5d  %s', $user->id, $user->getName()))
            ->expectsOutputToContain('Would sync 1 active members: 1 reactivate')
            ->doesntExpectOutputToContain('unchanged')
            ->doesntExpectOutputToContain('active again')
            ->assertSuccessful();
        $this->assertTrue($this->relations[$user->eboekhouden_id]['inactive']);

        $this->artisan('eboekhouden:sync', ['--apply' => true, '--user' => [$user->id]])
            ->expectsOutputToContain('Synced 1 active members: 1 reactivate')
            ->assertSuccessful();
        $this->assertFalse($this->relations[$user->eboekhouden_id]['inactive']);
        $this->assertNull($user->fresh()->eboekhouden_deactivated_at);
    }

    public function test_retrying_after_a_failed_reactivation_reactivates()
    {
        // the member returned, but making their relation active again failed (e-Boekhouden was unavailable)
        $user = $this->leaver('A');
        $this->relations[$user->eboekhouden_id]['inactive'] = true;
        User::withoutEvents(fn () => $user->forceFill([
            'lid_af' => null, 'eboekhouden_deactivated_at' => now()->subDay(), 'eboekhouden_sync_error' => 'Reactivating the relation failed: timeout',
        ])->save());

        $this->actingAs($this->admin)->post(route('eboekhouden.sync', $user))->assertSessionHas('message');

        $this->assertFalse($this->relations[$user->eboekhouden_id]['inactive']);
        $this->assertNull($user->fresh()->eboekhouden_deactivated_at);
        $this->assertNull($user->fresh()->eboekhouden_sync_error);
    }

    public function test_a_failed_reactivation_is_recorded()
    {
        $user = $this->leaver('A');
        $this->actingAs($this->admin)->post(route('eboekhouden.deactivate'), ['users' => [$user->id], 'confirm' => 1]);
        unset($this->relations[$user->eboekhouden_id]); // GET /v1/relation/{id} gives a 404

        $user->fresh()->makeActiveMember();

        $this->assertStringStartsWith('Reactivating the relation failed: ', $user->fresh()->eboekhouden_sync_error);
        $this->assertNotNull($user->fresh()->eboekhouden_deactivated_at);
    }

    public function test_retrying_a_failed_sync()
    {
        $user = User::withoutEvents(fn () => User::factory()->member()->create(['eboekhouden_sync_error' => 'timeout']));

        $this->actingAs($this->admin)->post(route('eboekhouden.sync', $user))->assertSessionHas('message');

        $this->assertNull($user->fresh()->eboekhouden_sync_error);
        $this->assertNotNull($user->fresh()->eboekhouden_id);
    }
}
