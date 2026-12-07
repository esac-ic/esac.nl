<?php

namespace Tests\Feature\Agenda;

use App\Models\AgendaItem;
use App\Models\User;
use App\Repositories\AgendaItemRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use TestCase;

class PublishedAgendaItemsTest extends TestCase
{
    use RefreshDatabase;

    private AgendaItem $published;
    private AgendaItem $hidden;
    private AgendaItem $scheduled;

    protected function setUp(): void
    {
        parent::setUp();
        $startDate = Carbon::now()->addMonth();
        $this->published = factory(AgendaItem::class)->create(['title' => 'Published event', 'startDate' => $startDate]);
        $this->hidden = factory(AgendaItem::class)->create(['title' => 'Hidden event', 'startDate' => $startDate, 'published_at' => null]);
        $this->scheduled = factory(AgendaItem::class)->create(['title' => 'Scheduled event', 'startDate' => $startDate, 'published_at' => Carbon::now()->addWeek()]);
    }

    /** @test */
    public function guests_only_see_published_events()
    {
        $this->assertEquals([$this->published->id], $this->agendaIds(['include_unpublished' => 1]));
        $this->assertEquals([$this->published->id], app(AgendaItemRepository::class)->getFirstXItems(10)->pluck('id')->all());

        $this->get('/ical')->assertOk()
            ->assertSee('Published event')
            ->assertDontSee('Hidden event')
            ->assertDontSee('Scheduled event');

        $this->get('/agenda/' . $this->published->id)->assertOk();
        $this->get('/agenda/' . $this->hidden->id)->assertNotFound();
        $this->get('/agenda/' . $this->scheduled->id)->assertNotFound();
    }

    /** @test */
    public function members_cannot_list_unpublished_events()
    {
        $this->actingAs(User::factory()->create());

        $this->assertEquals([$this->published->id], $this->agendaIds(['include_unpublished' => 1]));
        $this->get('/agenda/' . $this->hidden->id)->assertNotFound();
        $this->get('/forms/' . $this->hidden->id)->assertNotFound();
        $this->post('/forms/' . $this->hidden->id)->assertNotFound();
    }

    /** @test */
    public function event_managers_see_unpublished_events_in_the_admin_list()
    {
        foreach (['constants.Content_administrator', 'constants.Activity_administrator'] as $role) {
            $manager = User::factory()->create();
            $manager->roles()->attach(Config::get($role));
            $this->actingAs($manager);

            $this->assertEqualsCanonicalizing(
                [$this->published->id, $this->hidden->id, $this->scheduled->id],
                $this->agendaIds(['include_unpublished' => 1]),
            );
            // The public agenda looks the same for them as for everyone else
            $this->assertEquals([$this->published->id], $this->agendaIds());
            $this->get('/agenda/' . $this->hidden->id)->assertOk()->assertSee('This event is hidden.');
        }
    }

    /** @test */
    public function a_copied_event_starts_hidden()
    {
        $manager = User::factory()->create();
        $manager->roles()->attach(Config::get('constants.Activity_administrator'));

        $this->actingAs($manager)->get('/agendaItems/' . $this->published->id . '/copy');

        $this->assertNull(AgendaItem::latest('id')->first()->published_at);
    }

    /** @test */
    public function an_event_shows_up_once_its_publish_date_has_passed()
    {
        $this->travelTo(Carbon::now()->addWeek()->addMinute());

        $this->assertEqualsCanonicalizing([$this->published->id, $this->scheduled->id], $this->agendaIds());
    }

    private function agendaIds(array $query = []): array
    {
        $response = $this->getJson('/api/agenda?' . http_build_query($query))->assertOk();

        return collect($response->json('agendaItems'))->pluck('id')->all();
    }
}
