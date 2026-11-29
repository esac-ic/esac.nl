<?php

namespace Tests\Feature;

use App\CustomClasses\MailList\MailListFacade;
use Database\Seeders\ClearSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Mockery\MockInterface;
use TestCase;

/** The seeder must only empty the mail lists of a local Mailman container, never the real lists. */
class ClearSeederMailListsTest extends TestCase
{
    use RefreshDatabase;

    private function runSeeder(): void
    {
        $this->app->make(ClearSeeder::class)->setContainer($this->app)->__invoke();
    }

    public function test_does_not_touch_the_mail_lists_without_the_opt_in()
    {
        Config::set('mailman.clear_on_seed', false);
        $this->mock(MailListFacade::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('getAllMailListIds');
            $mock->shouldNotReceive('deleteAllUsersFromMailList');
        });

        $this->runSeeder();
    }

    public function test_never_in_production_even_with_the_opt_in()
    {
        Config::set('mailman.clear_on_seed', true);
        $this->app['env'] = 'production';

        $this->assertFalse(ClearSeeder::shouldClearMailLists());
    }

    public function test_never_empties_google_workspace_groups()
    {
        Config::set('mailman.clear_on_seed', true);
        Config::set('maillist.driver', 'google');

        $this->assertFalse(ClearSeeder::shouldClearMailLists());
    }

    public function test_empties_the_local_mail_lists_with_the_opt_in()
    {
        Config::set('mailman.clear_on_seed', true);
        $this->mock(MailListFacade::class, function (MockInterface $mock) {
            $mock->shouldReceive('getAllMailListIds')->once()->andReturn(['lid.esac.nl']);
            $mock->shouldReceive('deleteAllUsersFromMailList')->once()->withArgs(fn ($id) => $id === 'lid.esac.nl');
        });

        $this->runSeeder();
    }
}
