<?php

namespace Tests\Feature\EventLogListeners;

use App\Models\User;
use App\Models\UserEventLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

/** Changes of a member's details are logged: which fields and by whom, never the values. */
class LogMemberDetailsChangedTest extends \TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('eboekhouden.api_token', ''); // no e-Boekhouden sync here
        $this->member = User::factory()->member()->create([
            'firstname' => 'Piet', 'preposition' => null, 'lastname' => 'Jansen',
            'IBAN' => 'NL02ABNA0123456789', 'incasso' => false, 'phonenumber' => '0611111111',
        ]);
    }

    private function entries()
    {
        return UserEventLogEntry::where('event_type', 'MemberDetailsChanged')->get();
    }

    public function test_a_new_user_is_not_logged_as_a_change()
    {
        $this->assertCount(0, $this->entries());
    }

    public function test_which_fields_changed_and_who_changed_them_is_logged()
    {
        $admin = User::factory()->member()->create(['firstname' => 'Anna', 'preposition' => null, 'lastname' => 'Admin']);
        $this->actingAs($admin);

        $this->member->update(['street' => 'Nieuwe Straat', 'houseNumber' => '12', 'IBAN' => 'NL91ABNA0417164300']);

        [$entry] = $this->entries();
        $this->assertTrue($this->member->is($entry->user));
        $this->assertSame('Details of Piet Jansen changed: address, IBAN (by Anna Admin)', $entry->event_details);
    }

    public function test_long_names_and_many_changed_fields_are_logged_whole()
    {
        // longer than the 255 characters event_details used to hold
        $admin = User::factory()->member()->create(['firstname' => str_repeat('Anna', 20), 'preposition' => null, 'lastname' => 'Admin']);
        $this->actingAs($admin);
        $this->member->forceFill(['firstname' => str_repeat('Piet', 25), 'lastname' => str_repeat('Jansen', 16)])->saveQuietly();

        $this->member->update(['street' => 'Markt', 'houseNumber' => '1', 'zipcode' => '5611 EB', 'city' => 'Eindhoven',
            'country' => 'BE', 'phonenumber' => '0687654321', 'email' => 'new@example.org', 'IBAN' => 'NL91ABNA0417164300',
            'incasso' => true, 'preposition' => 'van']);

        [$entry] = $this->entries();
        $this->assertGreaterThan(255, mb_strlen($entry->event_details));
        $this->assertSame('Details of ' . str_repeat('Piet', 25) . ' van ' . str_repeat('Jansen', 16) . ' changed: preposition, '
            . 'address, postal code, city, country, phone number, email address, IBAN, incasso turned on (by '
            . str_repeat('Anna', 20) . ' Admin)', $entry->event_details);
        $this->assertSame('NL91ABNA0417164300', $this->member->fresh()->IBAN);
    }

    public function test_a_long_log_entry_is_stored_whole()
    {
        $entry = app(\App\Repositories\UserEventLogEntryRepository::class)->create([
            'event_type' => 'Test', 'event_details' => str_repeat('x', 300), 'user_id' => null,
        ]);

        $this->assertSame(str_repeat('x', 300), $entry->fresh()->event_details);
    }

    public function test_the_values_are_not_logged()
    {
        $this->member->update(['IBAN' => 'NL91ABNA0417164300', 'phonenumber' => '0687654321', 'email' => 'new@example.org']);

        [$entry] = $this->entries();
        $this->assertSame('Details of Piet Jansen changed: phone number, email address, IBAN', $entry->event_details);
        foreach (['NL91ABNA0417164300', 'NL02ABNA0123456789', '0687654321', 'new@example.org'] as $value) {
            $this->assertStringNotContainsString($value, $entry->event_details);
        }
    }

    public function test_incasso_on_and_off_is_logged()
    {
        $this->actingAs($this->member);

        $this->member->update(['incasso' => true]);
        $this->member->update(['incasso' => false]);

        $this->assertSame([
            'Details of Piet Jansen changed: incasso turned on (by themselves)',
            'Details of Piet Jansen changed: incasso turned off (by themselves)',
        ], $this->entries()->pluck('event_details')->all());
    }

    public function test_a_name_change_is_logged_with_the_new_name()
    {
        $this->member->update(['lastname' => 'de Vries']);

        $this->assertSame('Details of Piet de Vries changed: last name', $this->entries()->first()->event_details);
    }

    public function test_other_changes_are_not_logged()
    {
        $this->member->update(['remark' => 'climbs on Tuesdays', 'birthDay' => '2000-01-01']);

        $this->assertCount(0, $this->entries());
    }
}
