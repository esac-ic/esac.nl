<?php

namespace Tests\Feature\Eboekhouden;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use TestCase;

class TreasurerPageHintTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_shows_the_command_to_sync_everyone()
    {
        Config::set('eboekhouden.api_token', '');
        $admin = User::withoutEvents(fn () => User::factory()->member()->create());
        $admin->roles()->attach(Config::get('constants.Administrator'));
        User::withoutEvents(fn () => User::factory()->member()->create()); // not synced yet

        $this->actingAs($admin)->get(route('eboekhouden.index'))
            ->assertOk()
            ->assertSee('php artisan eboekhouden:sync');
    }
}
