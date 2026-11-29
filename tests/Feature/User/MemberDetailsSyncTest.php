<?php

namespace Tests\Feature\User;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Models\User;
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
        $user = $this->member(['incasso' => true]);
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('syncSafely')->once());

        $user->update([$field => $value]);
    }

    public function test_editing_a_member_in_the_admin_form_syncs_them()
    {
        $admin = $this->member();
        $admin->roles()->attach(Config::get('constants.Administrator'));
        $user = $this->member();
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('syncSafely')
            ->once()->withArgs(fn (User $synced) => $synced->is($user) && $synced->IBAN === 'NL91ABNA0417164300'));

        $this->actingAs($admin)->patch("/users/{$user->id}", array_merge($user->only([
            'email', 'firstname', 'preposition', 'lastname', 'street', 'houseNumber', 'city', 'zipcode', 'country',
            'phonenumber', 'emergencyNumber', 'emergencyHouseNumber', 'emergencystreet', 'emergencycity',
            'emergencyzipcode', 'emergencycountry', 'kind_of_member',
        ]), ['birthDay' => '1990-01-01', 'IBAN' => 'nl91 abna 0417 1643 00', 'incasso' => 'on', 'password' => '']))
            ->assertSessionHasNoErrors();
    }

    public function test_a_member_added_by_an_admin_is_synced()
    {
        $this->mock(EboekhoudenFacade::class, fn (MockInterface $mock) => $mock->shouldReceive('syncSafely')->once());

        User::factory()->member()->create();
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
        $user = $this->member();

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
