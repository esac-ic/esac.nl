<?php

namespace Tests\Feature\Eboekhouden;

use App\CustomClasses\MailList\MailListFacade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use TestCase;

/** The personal data of former members is removed from e-Boekhouden as the privacy policy says. */
class RemoveOldDataTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array> relations "in e-Boekhouden" */
    private array $relations = [];
    /** @var array<int, string[]> invoice dates per relation id */
    private array $invoices = [];
    /** @var int[] relation ids with an outstanding invoice */
    private array $outstanding = [];
    private int $nextId = 500;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-29 12:00');
        Config::set('eboekhouden.url', 'https://api.e-boekhouden.test');
        Config::set('eboekhouden.api_token', 'test-token');
        Config::set('custom.old_users_save_period', 2);

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if ($path === '/v1/session') {
                return Http::response(['token' => 'session-token', 'expiresIn' => 3600]);
            }
            if ($path === '/v1/mutation/invoice/outstanding') {
                $items = array_map(fn ($id) => ['relationId' => $id, 'outstandingAmount' => 30.0], $this->outstanding);
                return Http::response(['items' => $items, 'count' => count($items)]);
            }
            if ($path === '/v1/invoice') {
                $items = array_map(fn ($date) => ['relationId' => (int) $query['relationId'], 'date' => $date], $this->invoices[$query['relationId']] ?? []);
                return Http::response(['items' => $items, 'count' => count($items)]);
            }
            if (preg_match('#^/v1/relation/(\d+)$#', $path, $m) && isset($this->relations[$m[1]])) {
                if ($request->method() === 'PATCH') {
                    // like the real API: fields left out are kept, null clears a field (and GET leaves it out)
                    $this->relations[$m[1]] = array_filter(array_merge($this->relations[$m[1]], $request->data()), fn ($v) => $v !== null);
                    return Http::response('', 204);
                }
                return Http::response($this->relations[$m[1]]);
            }
            return Http::response(['message' => 'not found'], 404);
        });
    }

    private function formerMember(string $leftOn, array $attributes = []): User
    {
        $id = $this->nextId++;
        $this->relations[$id] = [
            'id' => $id, 'type' => 'P', 'code' => "lid_$id", 'name' => 'Piet Jansen', 'address' => 'Straat 1',
            'postalCode' => '5612 AB', 'city' => 'Eindhoven', 'country' => 'Nederland', 'phoneNumber' => '0612345678',
            'emailAddress' => 'piet@example.org', 'emailAddressInvoice' => 'piet@example.org',
            'emailAddressReminder' => 'piet@example.org', 'iban' => 'NL91ABNA0417164300', 'mandate' => true,
            'mandateType' => 'D', 'mandateSignedDate' => '2015-09-01', 'termOfPayment' => 21, 'inactive' => true,
            'note' => "Paid in cash 2016\n[esac.nl] Created by the website on 2015-09-01 10:00\n[esac.nl] Updated by the website on 2016-01-01 10:00",
        ];
        return User::withoutEvents(fn () => User::factory()->member()->create(array_merge([
            'lid_af' => $leftOn, 'eboekhouden_id' => $id,
        ], $attributes)));
    }

    private function relationOf(User $user): array
    {
        return $this->relations[$user->eboekhouden_id];
    }

    public function test_contact_details_and_mandate_are_removed_two_years_after_leaving()
    {
        $user = $this->formerMember('2024-06-01');

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])
            ->expectsOutputToContain('remove-contact')
            ->assertSuccessful();

        $relation = $this->relationOf($user);
        foreach (['phoneNumber', 'emailAddress', 'emailAddressInvoice', 'emailAddressReminder', 'mandateSignedDate'] as $field) {
            $this->assertArrayNotHasKey($field, $relation, "$field was not removed");
        }
        $this->assertFalse($relation['mandate']);
        // kept with the bookkeeping until the retention period has passed
        $this->assertSame('Piet Jansen', $relation['name']);
        $this->assertSame('Straat 1', $relation['address']);
        $this->assertSame('NL91ABNA0417164300', $relation['iban']);
        $this->assertSame('lid_' . $user->eboekhouden_id, $relation['code']);
        $this->assertTrue($relation['inactive']);
        // the earlier lines stay, the removal adds its own
        $this->assertStringStartsWith("Paid in cash 2016\n[esac.nl] Created by the website on 2015-09-01 10:00\n"
            . "[esac.nl] Updated by the website on 2016-01-01 10:00\n[esac.nl] Contact details removed by the website", $relation['note']);
        $this->assertNotNull($user->fresh()->eboekhouden_contact_removed_at);
        $this->assertNull($user->fresh()->eboekhouden_anonymised_at);
    }

    public function test_a_dry_run_changes_nothing()
    {
        $user = $this->formerMember('2024-06-01');
        $before = $this->relationOf($user);

        $this->artisan('eboekhouden:remove-old-data')
            ->expectsOutputToContain('Would do: 1 remove-contact')
            ->expectsOutputToContain('Nothing was changed')
            ->assertSuccessful();

        $this->assertSame($before, $this->relationOf($user));
        $this->assertNull($user->fresh()->eboekhouden_contact_removed_at);
        $this->assertSame([], collect(Http::recorded())->filter(fn ($pair) => $pair[0]->method() === 'PATCH')->all());
    }

    public function test_recent_leavers_and_members_are_not_touched()
    {
        $recent = $this->formerMember('2025-06-01');
        $member = $this->formerMember('2020-01-01', ['lid_af' => null]);
        $before = [$this->relationOf($recent), $this->relationOf($member)];

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])
            ->expectsOutputToContain('No former members')
            ->assertSuccessful();

        $this->assertSame($before, [$this->relationOf($recent), $this->relationOf($member)]);
    }

    public function test_nothing_is_removed_while_an_invoice_is_outstanding()
    {
        $user = $this->formerMember('2017-06-01');
        $this->outstanding = [$user->eboekhouden_id];
        $before = $this->relationOf($user);

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])
            ->expectsOutputToContain('has an outstanding invoice')
            ->assertSuccessful();

        $this->assertSame($before, $this->relationOf($user));
    }

    public function test_everything_is_removed_seven_years_after_the_end_of_the_year_of_leaving()
    {
        $old = $this->formerMember('2018-12-31'); // kept until the end of 2025
        $notYet = $this->formerMember('2019-01-02'); // kept until the end of 2026

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])->assertSuccessful();

        $relation = $this->relationOf($old);
        $this->assertSame('Former member lid_' . $old->eboekhouden_id, $relation['name']);
        foreach (['address', 'postalCode', 'city', 'country', 'iban', 'phoneNumber', 'emailAddress', 'mandateSignedDate'] as $field) {
            $this->assertArrayNotHasKey($field, $relation, "$field was not removed");
        }
        $this->assertSame('lid_' . $old->eboekhouden_id, $relation['code']);
        $this->assertMatchesRegularExpression('/^\[esac\.nl\] Created by the website.*\n\[esac\.nl\] Updated by the website.*\n'
            . '\[esac\.nl\] Anonymised by the website/m', $relation['note']);
        $this->assertNotNull($old->fresh()->eboekhouden_anonymised_at);
        $this->assertNotNull($old->fresh()->eboekhouden_contact_removed_at);

        // only the contact details yet
        $this->assertSame('NL91ABNA0417164300', $this->relationOf($notYet)['iban']);
        $this->assertNull($notYet->fresh()->eboekhouden_anonymised_at);
        $this->assertNotNull($notYet->fresh()->eboekhouden_contact_removed_at);
    }

    public function test_anonymising_also_removes_what_the_treasurer_added()
    {
        $user = $this->formerMember('2010-06-01');
        $this->relations[$user->eboekhouden_id] += [
            'gender' => 'm', 'freeText1' => 'student nr 1234567', 'freeText10' => 'Piet', 'mandateId' => 'ESAC-0042',
            'vatNumber' => 'NL000099998B57', 'companyRegistrationNumber' => '12345678',
        ];

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])->expectsOutputToContain('1 anonymise');

        $relation = $this->relationOf($user);
        foreach (['gender', 'freeText1', 'freeText10', 'mandateId', 'vatNumber', 'companyRegistrationNumber'] as $field) {
            $this->assertArrayNotHasKey($field, $relation, "$field was not removed");
        }
        // the treasurer's text ("Paid in cash 2016") goes, the website's history stays
        preg_match_all('/^(.*)$/m', $relation['note'], $lines);
        $this->assertSame(['Created', 'Updated', 'Anonymised'], array_map(
            fn ($line) => preg_replace('/^\[esac\.nl\] (.*) by the website.*$/', '$1', $line), $lines[1]));
    }

    public function test_a_later_invoice_postpones_anonymising()
    {
        $user = $this->formerMember('2017-06-01');
        $this->invoices[$user->eboekhouden_id] = ['2017-01-15', '2019-03-01']; // kept until the end of 2026

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])->assertSuccessful();

        $this->assertSame('NL91ABNA0417164300', $this->relationOf($user)['iban']);
        $this->assertNull($user->fresh()->eboekhouden_anonymised_at);
        $this->assertNotNull($user->fresh()->eboekhouden_contact_removed_at);

        $this->travelTo('2027-01-01 12:00');
        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])->expectsOutputToContain('from 2019 has passed');
        $this->assertNotNull($user->fresh()->eboekhouden_anonymised_at);

        // the whole history in the note: one line per one-time event, plus the last update
        preg_match_all('/^\[esac\.nl\] (.*) by the website/m', $this->relationOf($user)['note'], $lines);
        $this->assertSame(['Created', 'Updated', 'Contact details removed', 'Anonymised'], $lines[1]);
    }

    public function test_each_step_is_done_once()
    {
        $this->formerMember('2024-06-01');
        $this->formerMember('2010-06-01');
        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])->expectsOutputToContain('Done: 1 remove-contact, 1 anonymise');
        $patches = fn () => collect(Http::recorded())->filter(fn ($pair) => $pair[0]->method() === 'PATCH')->count();
        $this->assertSame(2, $patches());

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])->expectsOutputToContain('Done: nothing');

        $this->assertSame(2, $patches());
    }

    public function test_an_error_for_one_does_not_stop_the_others()
    {
        $broken = $this->formerMember('2024-06-01');
        unset($this->relations[$broken->eboekhouden_id]); // 404
        $user = $this->formerMember('2024-06-01');

        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])
            ->expectsOutputToContain('1 error, 1 remove-contact')
            ->assertFailed();

        $this->assertNull($broken->fresh()->eboekhouden_contact_removed_at);
        $this->assertNotNull($user->fresh()->eboekhouden_contact_removed_at);
    }

    public function test_a_member_who_returns_and_leaves_again_has_their_data_removed_again()
    {
        $user = $this->formerMember('2022-06-01');
        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])->expectsOutputToContain('1 remove-contact');
        $this->assertArrayNotHasKey('emailAddress', $this->relationOf($user));

        // they come back: the sync puts their contact details in e-Boekhouden again
        $this->mock(MailListFacade::class)->shouldIgnoreMissing(); // the mail lists are not part of this test
        $this->actingAs(User::withoutEvents(fn () => User::factory()->member()->create()));
        $user->fresh()->makeActiveMember();
        $this->assertSame($user->email, $this->relationOf($user)['emailAddress']);
        $this->assertNull($user->fresh()->eboekhouden_contact_removed_at);

        // and leave again, more than two years ago
        $user->fresh()->removeAsActiveMember();
        $this->travelTo('2029-06-01 12:00');
        $this->artisan('eboekhouden:remove-old-data', ['--apply' => true])
            ->expectsOutputToContain('1 remove-contact')
            ->assertSuccessful();

        $this->assertArrayNotHasKey('emailAddress', $this->relationOf($user));
        $this->assertArrayNotHasKey('phoneNumber', $this->relationOf($user));
    }
}
