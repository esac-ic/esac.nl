<?php

namespace Tests\Unit\Eboekhouden;

use App\CustomClasses\Eboekhouden\AmbiguousRelationException;
use App\CustomClasses\Eboekhouden\Eboekhouden;
use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use TestCase;

/**
 * Mimick the API of e-boekhouden.nl
 */
class RelationSyncTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array> the relations "in e-Boekhouden", by id */
    private array $relations = [];
    private int $nextId = 500;
    /** @var array<string, int> requests the fake API received, per "METHOD /path" (retries included) */
    private array $attempts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('eboekhouden.url', 'https://api.e-boekhouden.test');
        Config::set('eboekhouden.api_token', 'test-token');
        $this->fakeApi();
    }

    private function fakeApi(array $failWith = []): void
    {
        Http::fake(function (Request $request) use (&$failWith) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $key = $request->method() . ' ' . $path;
            $this->attempts[$key] = ($this->attempts[$key] ?? 0) + 1;
            if (isset($failWith[$key]) && $failWith[$key]) {
                return Http::response(['message' => 'failed'], array_shift($failWith[$key]));
            }

            if ($key === 'POST /v1/session') {
                return Http::response(['token' => 'session-token', 'expiresIn' => 3600]);
            }
            if ($key === 'GET /v1/relation') {
                $items = collect($this->relations)->filter(fn ($r) => isset($query['code'])
                    ? strcasecmp($r['code'] ?? '', $query['code']) === 0
                    : strcasecmp($r['emailAddress'] ?? '', $query['email'] ?? "\0") === 0)->values();
                return Http::response(['items' => $items->map(fn ($r) => ['id' => $r['id'], 'type' => $r['type'] ?? 'P', 'code' => $r['code']])->all(), 'count' => $items->count()]);
            }
            if ($key === 'POST /v1/relation') {
                $id = $this->nextId++;
                $this->relations[$id] = ['id' => $id, 'date' => '2026-11-29T00:00:00+01:00'] + $request->data();
                return Http::response(['id' => $id, 'code' => $request['code']], 201);
            }
            if (preg_match('#^(GET|PATCH) /v1/relation/(\d+)$#', $key, $m)) {
                if (!isset($this->relations[$m[2]])) {
                    return Http::response(['message' => 'not found'], 404);
                }
                if ($m[1] === 'PATCH') {
                    // like the real API: fields left out are kept, the response is 204 without a body
                    $this->relations[$m[2]] = array_merge($this->relations[$m[2]], $request->data());
                    return Http::response('', 204);
                }
                return Http::response($this->relations[$m[2]]);
            }
            return Http::response(['message' => "unexpected $key"], 500);
        });
    }

    private function relation(array $fields): array
    {
        $id = $this->nextId++;
        return $this->relations[$id] = array_merge([
            'id' => $id, 'type' => 'P', 'code' => "R$id", 'name' => 'Old Name', 'date' => '2020-01-01T00:00:00+01:00',
            'termOfPayment' => 30, 'freeText1' => 'kept by the treasurer', 'note' => "Paid in cash 2024\n", 'inactive' => false,
            'mandate' => true, 'mandateType' => 'D', 'mandateSignedDate' => '2019-09-01',
        ], $fields);
    }

    private function member(array $attributes = []): User
    {
        return User::withoutEvents(fn () => User::factory()->member()->create(array_merge([
            'email' => 'piet@example.org', 'IBAN' => 'NL02ABNA0123456789', 'incasso' => true,
        ], $attributes)));
    }

    private function facade(): EboekhoudenFacade
    {
        return $this->app->make(EboekhoudenFacade::class);
    }

    private function sent(string $method, string $pathPrefix): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => $r->method() === $method && str_starts_with(parse_url($r->url(), PHP_URL_PATH), $pathPrefix))
            ->values()->all();
    }

    public function test_creates_a_relation_when_none_exists()
    {
        $user = $this->member();

        $this->assertSame('create', $this->facade()->syncRelation($user)->action);

        [$post] = $this->sent('POST', '/v1/relation');
        $this->assertSame("lid_{$user->id}", $post['code']);
        $this->assertSame('P', $post['type']);
        $this->assertSame('NL02ABNA0123456789', $post['iban']);
        $this->assertStringStartsWith('[esac.nl] Created by the website', $post['note']);
        $this->assertSame($post['code'], $this->relations[$user->fresh()->eboekhouden_id]['code']);
    }

    public function test_an_exact_code_match_is_linked_not_a_partial_one()
    {
        $user = $this->member();
        $this->relation(['code' => "lid_{$user->id}0", 'emailAddress' => 'someone@else.org']);
        $exact = $this->relation(['code' => "lid_{$user->id}", 'emailAddress' => 'old@address.org']);

        $this->assertSame('link', $this->facade()->syncRelation($user)->action);

        $this->assertSame($exact['id'], $user->fresh()->eboekhouden_id);
        $this->assertSame([], $this->sent('POST', '/v1/relation'));
    }

    public function test_a_relation_entered_by_hand_is_found_by_email_and_linked_instead_of_duplicated()
    {
        $user = $this->member(['firstname' => 'Piet', 'preposition' => null, 'lastname' => 'Jansen']);
        $existing = $this->relation(['code' => 'DEB0012', 'name' => 'Jansen, Piet', 'emailAddress' => 'Piet@Example.org']);

        $result = $this->facade()->syncRelation($user);

        $this->assertSame('link', $result->action);
        $this->assertSame('DEB0012', $result->relation['code']); // the relation that was found, shown by a dry run
        $this->assertSame($existing['id'], $user->fresh()->eboekhouden_id);
        $this->assertSame([], $this->sent('POST', '/v1/relation'));
        // the website's fields are updated, the treasurer's are kept
        $relation = $this->relations[$existing['id']];
        $this->assertSame($user->getName(), $relation['name']);
        $this->assertSame('DEB0012', $relation['code']);
        $this->assertSame(30, $relation['termOfPayment']);
        $this->assertSame('kept by the treasurer', $relation['freeText1']);
        $this->assertSame('2019-09-01', $relation['mandateSignedDate']);
        $this->assertStringStartsWith("Paid in cash 2024\n[esac.nl] Updated by the website", $relation['note']);
    }

    public static function sameNames(): array
    {
        return [
            'full name' => ['Piet Jansen'],
            'last name first' => ['Jansen, Piet'],
            'with preposition and accents' => ['Piët van Jansen'],
        ];
    }

    /** @dataProvider sameNames */
    public function test_an_email_match_with_the_same_name_is_linked(string $name)
    {
        $user = $this->member(['firstname' => 'Piet', 'preposition' => 'van', 'lastname' => 'Jansen']);
        $existing = $this->relation(['code' => 'DEB0012', 'name' => $name, 'emailAddress' => 'piet@example.org']);

        $this->assertSame('link', $this->facade()->syncRelation($user)->action);
        $this->assertSame($existing['id'], $user->fresh()->eboekhouden_id);
    }

    public static function initialsWithASecondDetail(): array
    {
        return [
            'the same IBAN' => [['iban' => 'NL02 ABNA 0123 4567 89']],
            'the same postcode and house number' => [['postalCode' => '5612 AB', 'address' => 'Kerkstraat 3 a']],
        ];
    }

    /** @dataProvider initialsWithASecondDetail */
    public function test_an_email_match_with_only_an_initial_is_linked_when_a_second_detail_matches(array $fields)
    {
        $user = $this->member(['firstname' => 'Piet', 'preposition' => null, 'lastname' => 'Jansen',
            'zipcode' => '5612AB', 'street' => 'Kerkstraat', 'houseNumber' => '3a']);
        $existing = $this->relation(['code' => 'DEB0012', 'name' => 'Jansen, P.', 'emailAddress' => 'piet@example.org',
            'iban' => 'NL91ABNA0417164300', 'postalCode' => '1234 XY', 'address' => 'Dorpsstraat 1', ...$fields]);

        $this->assertSame('link', $this->facade()->syncRelation($user)->action);
        $this->assertSame($existing['id'], $user->fresh()->eboekhouden_id);
    }

    public static function initialsWithoutASecondDetail(): array
    {
        return [
            'nothing else matches' => [[]],
            'only the postcode' => [['postalCode' => '5612 AB']],
            'another house number with the same digit' => [['postalCode' => '5612 AB', 'address' => 'Kerkstraat 30']],
        ];
    }

    /** @dataProvider initialsWithoutASecondDetail */
    public function test_an_email_match_with_only_an_initial_and_nothing_else_is_not_linked(array $fields)
    {
        // "M. Jansen" can be Maria, the parent of Mila who signed up with the family email address
        $user = $this->member(['firstname' => 'Piet', 'preposition' => null, 'lastname' => 'Jansen',
            'zipcode' => '5612AB', 'street' => 'Kerkstraat', 'houseNumber' => '3']);
        $other = $this->relation(['code' => 'DEB0012', 'name' => 'P. Jansen', 'emailAddress' => 'piet@example.org',
            'iban' => 'NL91ABNA0417164300', 'postalCode' => '1234 XY', 'address' => 'Dorpsstraat 1', ...$fields]);

        $this->assertFalse($this->facade()->syncSafely($user));

        $this->assertNull($user->fresh()->eboekhouden_id);
        $this->assertStringContainsString('only an initial without the same IBAN or address', $user->fresh()->eboekhouden_sync_error);
        $this->assertSame('P. Jansen', $this->relations[$other['id']]['name']);
        $this->assertSame([], $this->sent('PATCH', '/v1/relation'));
    }

    public static function otherNames(): array
    {
        return [
            'a parent' => ['Jan Jansen', 'P'],
            'the family' => ['Familie Jansen', 'P'],
            'a business' => ['Klimhal Eindhoven B.V.', 'B'],
        ];
    }

    /** @dataProvider otherNames */
    public function test_an_email_match_with_another_name_is_not_linked_or_overwritten(string $name, string $type)
    {
        // e.g. a junior who signed up with the family email address: overwriting the parent's relation would put
        // the junior's name, IBAN and mandate on it
        $user = $this->member(['firstname' => 'Piet', 'preposition' => null, 'lastname' => 'Jansen']);
        $other = $this->relation(['code' => 'DEB0012', 'type' => $type, 'name' => $name, 'emailAddress' => 'piet@example.org']);

        $this->assertFalse($this->facade()->syncSafely($user));

        $this->assertNull($user->fresh()->eboekhouden_id);
        $this->assertStringContainsString("set its code to lid_{$user->id}", $user->fresh()->eboekhouden_sync_error);
        $this->assertSame($name, $this->relations[$other['id']]['name']);
        $this->assertSame([], $this->sent('PATCH', '/v1/relation'));
        $this->assertSame([], $this->sent('POST', '/v1/relation'));
    }

    public function test_after_the_treasurer_sets_the_code_the_relation_is_linked()
    {
        $user = $this->member(['firstname' => 'Piet', 'preposition' => null, 'lastname' => 'Jansen']);
        $other = $this->relation(['code' => 'DEB0012', 'name' => 'P. de Vries', 'emailAddress' => 'piet@example.org']);
        $this->assertFalse($this->facade()->syncSafely($user));

        $this->relations[$other['id']]['code'] = "lid_{$user->id}";

        $this->assertTrue($this->facade()->syncSafely($user));
        $this->assertSame($other['id'], $user->fresh()->eboekhouden_id);
    }

    public function test_a_relation_linked_to_another_member_is_not_linked_again()
    {
        $relation = $this->relation(['emailAddress' => 'shared@example.org']);
        $first = $this->member(['email' => 'first@example.org', 'eboekhouden_id' => $relation['id']]);
        $second = $this->member(['email' => 'shared@example.org']);

        $this->assertFalse($this->facade()->syncSafely($second));

        $this->assertNull($second->fresh()->eboekhouden_id);
        $this->assertStringContainsString("already linked to {$first->getName()}", $second->fresh()->eboekhouden_sync_error);
        $this->assertSame('Old Name', $this->relations[$relation['id']]['name']);
    }

    public function test_the_already_linked_error_says_how_the_relation_was_found()
    {
        $first = $this->member(['email' => 'first@example.org']);
        $second = $this->member(['email' => 'second@example.org']);
        $relation = $this->relation(['code' => "lid_{$second->id}", 'emailAddress' => 'first@example.org']);
        User::withoutEvents(fn () => $first->forceFill(['eboekhouden_id' => $relation['id']])->save());

        $this->assertFalse($this->facade()->syncSafely($second));

        $error = $second->fresh()->eboekhouden_sync_error;
        $this->assertStringContainsString("lid_{$second->id} in e-Boekhouden (found by its code) is already linked to {$first->getName()}", $error);
        $this->assertStringNotContainsString('email', $error);
    }

    public function test_two_relations_with_the_member_email_are_not_guessed()
    {
        $user = $this->member();
        $this->relation(['emailAddress' => 'piet@example.org']);
        $this->relation(['emailAddress' => 'PIET@example.org']);

        $this->assertFalse($this->facade()->syncSafely($user));

        $this->assertNull($user->fresh()->eboekhouden_id);
        $this->assertStringContainsString('2 relations in e-Boekhouden have the email address', $user->fresh()->eboekhouden_sync_error);
        $this->assertSame([], $this->sent('POST', '/v1/relation'));

        $this->expectException(AmbiguousRelationException::class);
        $this->facade()->syncRelation($user);
    }

    public function test_nothing_is_written_when_nothing_changed_and_the_note_does_not_grow()
    {
        $user = $this->member();
        $this->facade()->syncRelation($user);
        $user = $user->fresh();

        $this->assertSame('unchanged', $this->facade()->syncRelation($user)->action);
        $this->assertSame([], $this->sent('PATCH', '/v1/relation'));

        foreach (['NL91ABNA0417164300', 'NL02ABNA0123456789', 'NL91ABNA0417164300'] as $iban) {
            User::withoutEvents(fn () => $user->update(['IBAN' => $iban]));
            $this->assertSame('update', $this->facade()->syncRelation($user)->action);
        }
        // the created line stays, the update line is replaced
        $note = $this->relations[$user->eboekhouden_id]['note'];
        $this->assertSame(1, substr_count($note, '[esac.nl] Created by the website'));
        $this->assertSame(1, substr_count($note, '[esac.nl] Updated by the website'));
        $this->assertSame(2, substr_count($note, '[esac.nl]'));
        $this->assertCount(3, $this->sent('PATCH', '/v1/relation'));
    }

    public function test_a_sync_never_changes_whether_a_relation_is_inactive()
    {
        $user = $this->member();
        $relation = $this->relation(['code' => "lid_{$user->id}", 'emailAddress' => 'piet@example.org', 'inactive' => true]);

        $this->facade()->syncRelation($user);

        $this->assertTrue($this->relations[$relation['id']]['inactive']);
    }

    public function test_the_mandate_is_signed_on_the_day_incasso_was_turned_on()
    {
        $this->travelTo('2026-03-04 12:00');
        $user = User::factory()->member()->create(['email' => 'piet@example.org', 'incasso' => true]); // created: synced
        $this->assertSame('2026-03-04', $user->fresh()->incasso_signed_at->format('Y-m-d'));

        [$post] = $this->sent('POST', '/v1/relation');
        $this->assertTrue($post['mandate']);
        $this->assertSame('D', $post['mandateType']);
        $this->assertSame('2026-03-04', $post['mandateSignedDate']);
    }

    public function test_no_mandate_details_without_incasso()
    {
        $user = $this->member(['incasso' => false]);

        $this->facade()->syncRelation($user);

        [$post] = $this->sent('POST', '/v1/relation');
        $this->assertFalse($post['mandate']);
        $this->assertArrayNotHasKey('mandateType', $post->data());
        $this->assertArrayNotHasKey('mandateSignedDate', $post->data());
    }

    public function test_turning_on_incasso_gives_a_new_mandate_and_turning_it_off_keeps_the_details()
    {
        $user = $this->member(['incasso' => false]);
        $relation = $this->relation(['code' => "lid_{$user->id}", 'emailAddress' => 'piet@example.org', 'mandate' => false, 'mandateType' => 'E', 'mandateSignedDate' => '2019-09-01']);
        User::withoutEvents(fn () => $user->forceFill(['eboekhouden_id' => $relation['id']])->save());

        $this->travelTo('2026-05-06 09:00');
        $user->update(['incasso' => true]); // updated: synced
        $this->assertSame('2026-05-06', $user->fresh()->incasso_signed_at->format('Y-m-d'));
        $this->assertTrue($this->relations[$relation['id']]['mandate']);
        $this->assertSame('D', $this->relations[$relation['id']]['mandateType']);
        $this->assertSame('2026-05-06', $this->relations[$relation['id']]['mandateSignedDate']);
        $this->assertSame('unchanged', $this->facade()->syncRelation($user->fresh())->action);

        $this->travelTo('2026-07-08 09:00');
        $user->fresh()->update(['incasso' => false]);
        $this->assertNull($user->fresh()->incasso_signed_at);
        $this->assertFalse($this->relations[$relation['id']]['mandate']);
        $this->assertSame('2026-05-06', $this->relations[$relation['id']]['mandateSignedDate']);
    }

    public function test_a_linked_mandate_without_a_date_gets_one_and_a_dated_one_is_kept()
    {
        $user = $this->member();
        User::withoutEvents(fn () => $user->forceFill(['incasso_signed_at' => '2025-02-03'])->save());
        $undated = $this->relation(['name' => $user->getName(), 'emailAddress' => 'piet@example.org', 'mandate' => true, 'mandateType' => '', 'mandateSignedDate' => '']);

        $this->facade()->syncRelation($user->fresh());

        $this->assertSame('D', $this->relations[$undated['id']]['mandateType']);
        $this->assertSame('2025-02-03', $this->relations[$undated['id']]['mandateSignedDate']);

        // the treasurer corrects the date in e-Boekhouden: the website keeps it
        $this->relations[$undated['id']]['mandateSignedDate'] = '2024-12-01';
        $this->assertSame('unchanged', $this->facade()->syncRelation($user->fresh())->action);
    }

    public function test_a_dry_run_writes_nothing()
    {
        $user = $this->member();

        $this->assertSame('create', $this->facade()->syncRelation($user, dryRun: true)->action);

        $this->assertSame([], $this->sent('POST', '/v1/relation'));
        $this->assertNull($user->fresh()->eboekhouden_id);
    }

    public function test_an_error_without_a_body_still_says_what_went_wrong()
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn (Request $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/v1/session')
            ? Http::response(['token' => 'session-token', 'expiresIn' => 3600])
            : Http::response('', 502));
        $user = $this->member();

        $this->assertFalse($this->facade()->syncSafely($user));

        $this->assertStringContainsString('HTTP 502', $user->fresh()->eboekhouden_sync_error);
    }

    public function test_rate_limits_are_retried()
    {
        $this->fakeApi(['POST /v1/relation' => [429]]);
        $user = $this->member();

        $this->assertTrue($this->facade()->syncSafely($user));

        $this->assertSame(2, $this->attempts['POST /v1/relation']);
        $this->assertNotNull($user->fresh()->eboekhouden_id);
    }

    public function test_a_second_sync_of_a_member_does_not_run_while_the_first_one_does()
    {
        // e.g. the queued sync after approving the member and the treasurer's Sync button: both would create a relation
        $user = $this->member();
        $running = Cache::lock("eboekhouden-sync:{$user->id}", 120);
        $running->get();
        $facade = new class($this->app->make(Eboekhouden::class)) extends EboekhoudenFacade {
            protected int $syncLockWait = 0;
        };

        $result = $facade->syncAndRecord($user);

        $this->assertFalse($result->succeeded());
        $this->assertStringContainsString('still running', $result->error);
        $this->assertSame([], $this->sent('POST', '/v1/relation'));
        $this->assertNull($user->fresh()->eboekhouden_sync_error); // the running sync records its own result

        $running->release();
        $this->assertSame('create', $facade->syncAndRecord($user)->action);
        $this->assertSame('unchanged', $facade->syncAndRecord($user->fresh())->action); // and the lock was released
        $this->assertCount(1, $this->sent('POST', '/v1/relation'));
    }

    public function test_a_sync_works_with_the_member_as_saved_by_the_sync_before_it()
    {
        // e.g. it waited for the lock while the other sync linked the relation: no second lookup or relation
        $user = $this->member();
        $relation = $this->relation(['code' => "lid_{$user->id}", 'name' => $user->getName(), 'emailAddress' => 'piet@example.org']);
        User::whereKey($user->id)->update(['eboekhouden_id' => $relation['id']]); // $user still has no eboekhouden_id

        $this->assertSame('update', $this->facade()->syncAndRecord($user)->action);

        $this->assertSame($relation['id'], $user->eboekhouden_id);
        $this->assertArrayNotHasKey('GET /v1/relation', $this->attempts); // went straight to the linked relation
        $this->assertSame([], $this->sent('POST', '/v1/relation'));
    }
}
