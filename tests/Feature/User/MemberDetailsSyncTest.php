<?php

namespace Tests\Feature\User;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Models\User;
use App\Models\UserEventLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use TestCase;

class MemberDetailsSyncTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = []): User
    {
        return User::withoutEvents(fn () => User::factory()->member()->create($attributes));
    }

    public static function syncedChanges(): array
    {
        return [
            'IBAN' => ['IBAN', 'NL91ABNA0417164300'],
            'direct debit' => ['incasso', false],
            'email' => ['email', 'new-address@example.org'],
            'name' => ['lastname', 'Jansen'],
            'address' => ['street', 'Kerkstraat'],
        ];
    }

    /** @dataProvider syncedChanges */
    public function test_a_change_of_a_synced_detail_syncs_the_member(string $field, $value)
    {
        $user = $this->member(['incasso' => true, 'eboekhouden_id' => 42]);
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('syncSafely')->once());

        $user->update([$field => $value]);
    }

    public function test_editing_a_member_in_the_admin_form_syncs_them()
    {
        $admin = $this->member();
        $admin->roles()->attach(Config::get('constants.Administrator'));
        $user = $this->member(['eboekhouden_id' => 42]);
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('syncSafely')
            ->once()->withArgs(fn (User $synced) => $synced->is($user) && $synced->IBAN === 'NL91ABNA0417164300'));

        $this->actingAs($admin)->patch("/users/{$user->id}", array_merge($user->only([
            'email', 'firstname', 'preposition', 'lastname', 'street', 'houseNumber', 'city', 'zipcode', 'country',
            'phonenumber', 'emergencyNumber', 'emergencyHouseNumber', 'emergencystreet', 'emergencycity',
            'emergencyzipcode', 'emergencycountry', 'kind_of_member',
        ]), ['birthDay' => '1990-01-01', 'IBAN' => 'nl91 abna 0417 1643 00', 'incasso' => 'on', 'password' => '']))
            ->assertSessionHasNoErrors();
    }

    private function editForm(User $user, array $changes): array
    {
        return array_merge($user->only([
            'email', 'firstname', 'preposition', 'lastname', 'street', 'houseNumber', 'city', 'zipcode', 'country',
            'phonenumber', 'emergencyNumber', 'emergencyHouseNumber', 'emergencystreet', 'emergencycity',
            'emergencyzipcode', 'emergencycountry', 'kind_of_member', 'IBAN',
        ]), ['birthDay' => '1990-01-01', 'password' => ''], $changes);
    }

    public function test_saving_the_form_without_changing_a_synced_detail_does_not_sync_or_log()
    {
        $admin = $this->member();
        $admin->roles()->attach(Config::get('constants.Administrator'));
        $user = User::find($this->member(['incasso' => true])->id);
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldNotReceive('syncSafely'));

        $this->actingAs($admin)->patch("/users/{$user->id}", $this->editForm($user, ['emergencyNumber' => '112', 'incasso' => 'on']))
            ->assertSessionHasNoErrors();

        $this->assertSame('112', $user->fresh()->emergencyNumber);
        $this->assertSame(0, UserEventLogEntry::where('event_type', 'MemberDetailsChanged')->count());
    }

    public function test_turning_off_incasso_in_the_form_syncs_and_logs()
    {
        $admin = $this->member();
        $admin->roles()->attach(Config::get('constants.Administrator'));
        $user = User::find($this->member(['incasso' => true, 'eboekhouden_id' => 42])->id);
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('syncSafely')->once());

        $this->actingAs($admin)->patch("/users/{$user->id}", $this->editForm($user, []))->assertSessionHasNoErrors();

        $this->assertSame(0, $user->fresh()->incasso);
        $this->assertStringContainsString('incasso turned off',
            UserEventLogEntry::where('event_type', 'MemberDetailsChanged')->sole()->event_details);
    }

    public function test_a_member_added_by_an_admin_is_synced()
    {
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('syncSafely')->once());

        User::factory()->member()->create();
    }

    public function test_a_change_does_not_create_or_link_a_relation_for_an_unlinked_member()
    {
        Config::set('eboekhouden.api_token', 'test-token');
        Http::fake();
        $user = $this->member();

        $user->update(['IBAN' => 'NL91ABNA0417164300']);

        Http::assertNothingSent();
        $this->assertNull($user->fresh()->eboekhouden_id);
        $this->assertSame("Details of {$user->getName()} changed: IBAN",
            UserEventLogEntry::where('event_type', 'MemberDetailsChanged')->sole()->event_details);
    }

    public function test_other_changes_do_not_sync()
    {
        $user = $this->member();
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldNotReceive('syncSafely'));

        $user->update(['remark' => 'something else', 'emergencyNumber' => '112']);
    }

    public function test_a_failing_api_does_not_break_saving_the_member()
    {
        Config::set('eboekhouden.api_token', 'test-token');
        Http::fake(['*' => Http::response(['message' => 'down'], 503)]);
        $user = $this->member(['eboekhouden_id' => 42]);

        $user->update(['IBAN' => 'NL91ABNA0417164300']);

        $this->assertSame('NL91ABNA0417164300', $user->fresh()->IBAN);
        $this->assertNotNull($user->fresh()->eboekhouden_sync_error);
    }

    public function test_pending_and_old_members_are_not_synced()
    {
        Config::set('eboekhouden.api_token', 'test-token');
        Http::fake();
        $pending = User::withoutEvents(fn () => User::factory()->pending()->create());
        $old = $this->member(['lid_af' => now()->subMonth()]);

        $pending->update(['IBAN' => 'NL91ABNA0417164300']);
        $old->update(['IBAN' => 'NL91ABNA0417164300']);

        Http::assertNothingSent();
    }

    public function test_nothing_is_sent_without_an_api_token()
    {
        Config::set('eboekhouden.api_token', '');
        Http::fake();

        $this->member()->update(['IBAN' => 'NL91ABNA0417164300']);

        Http::assertNothingSent();
    }
}
