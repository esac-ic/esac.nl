<?php

namespace App\CustomClasses\Eboekhouden;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class EboekhoudenFacade
{
    private const WRITABLE_FIELDS = [
        'type', 'code', 'name', 'salutation', 'contact', 'gender', 'address', 'postalCode', 'city', 'country',
        'address2', 'postalCode2', 'city2', 'country2', 'phoneNumber', 'mobilePhoneNumber', 'faxNumber',
        'emailAddress', 'emailAddressInvoice', 'emailAddressReminder', 'website', 'note', 'vatNumber', 'inactive',
        'termOfPayment', 'companyRegistrationNumber', 'iban', 'bic', 'freeText1', 'freeText2', 'freeText3',
        'freeText4', 'freeText5', 'freeText6', 'freeText7', 'freeText8', 'freeText9', 'freeText10',
        'doNotReceiveNewsletters', 'ledgerId', 'mandate', 'mandateType', 'mandateId', 'mandateSignedDate',
    ];

    private const MAX_LENGTHS = [
        'name' => 100, 'address' => 150, 'postalCode' => 50, 'city' => 50, 'country' => 50,
        'phoneNumber' => 50, 'emailAddress' => 150, 'iban' => 50, 'note' => 40000,
    ];

    /** How long a sync of one member may hold its lock. */
    private const SYNC_LOCK_SECONDS = 120;

    /** How long another sync of that member waits for the lock. */
    protected int $syncLockWait = 30;

    /** The bookkeeping (with the relations in it) must be kept this many years after the end of the booking year. */
    public const RETENTION_YEARS = 7;

    /**
     * Contact details of a relation, removed with the member's data (privacy policy: two years after leaving).
     * The website's own copy of these is removed then by remove:oldUsers.
     */
    private const CONTACT_FIELDS = [
        'phoneNumber', 'mobilePhoneNumber', 'faxNumber', 'emailAddress', 'emailAddressInvoice', 'emailAddressReminder',
    ];

    /** The rest of the personal data, kept with the bookkeeping until the retention period has passed. */
    private const ADMINISTRATION_FIELDS = [
        'salutation', 'contact', 'address', 'postalCode', 'city', 'country', 'address2', 'postalCode2', 'city2',
        'country2', 'website', 'iban', 'bic',
    ];

    private const OTHER_PERSONAL_FIELDS = [
        'gender', 'freeText1', 'freeText2', 'freeText3', 'freeText4', 'freeText5', 'freeText6', 'freeText7', 'freeText8',
        'freeText9', 'freeText10', 'mandateId', 'vatNumber', 'companyRegistrationNumber',
    ];

    /** Only the update line "[esac.nl] Updated by the website on <Y-m-d H:i>" is replaced, one-time events (created, contact details removed, anonymised) add their own line */
    private const UPDATED_LINE = '/^\[esac\.nl\] Updated by the website[^\n]*$/m';

    public function __construct(private readonly Eboekhouden $api)
    {
    }

    public function isConfigured(): bool
    {
        return (string) config('eboekhouden.api_token') !== '';
    }

    /**
     * What's wrong with the connection to e-Boekhouden, or null. The treasurer page shows this on every load, so
     * e-Boekhouden is asked at most once a minute (every 15 seconds while there's a problem, so a fix shows soon).
     */
    public function connectionProblem(): ?string
    {
        if (!$this->isConfigured()) {
            return null;
        }
        $checked = Cache::get(self::connectionCacheKey());
        if (is_array($checked)) {
            return $checked['problem'];
        }
        $problem = $this->checkConnection();
        Cache::put(self::connectionCacheKey(), ['problem' => $problem], $problem === null ? 60 : 15);
        return $problem;
    }

    private static function connectionCacheKey(): string
    {
        return 'eboekhouden-connection-problem:' . sha1(config('eboekhouden.url') . '|' . config('eboekhouden.api_token'));
    }

    private function checkConnection(): ?string
    {
        try {
            $this->api->get('/v1/relation?limit=1');
            return null;
        } catch (RequestException $e) {
            return match ($e->response->json('code')) {
                'API_SESSION_004' => 'The e-Boekhouden API token has expired: create a new one in e-Boekhouden and set it as EBOEKHOUDEN_API_TOKEN. Until then nothing is synced.',
                'API_SESSION_005' => 'The e-Boekhouden API token is invalid: check EBOEKHOUDEN_API_TOKEN. Until then nothing is synced.',
                default => 'e-Boekhouden refused the connection (' . ($e->response->json('title') ?? "HTTP {$e->response->status()}") . '). Until it works nothing is synced.',
            };
        } catch (ConnectionException) {
            return "e-Boekhouden can't be reached right now, syncing fails until it can.";
        }
    }

    public static function relationCode(User $user): string
    {
        return "lid_{$user->id}";
    }

    public function shouldSync(User $user): bool
    {
        return $user->exists && !$user->trashed() && !$user->isPendingMember() && !$user->isOldMember();
    }

    /**
     * Syncs the member and records the result on the user (eboekhouden_sync_error),
     * so a failure shows on the treasurer's page instead of breaking whatever saved the user.
     *
     * @return bool whether the sync succeeded (or wasn't needed)
     */
    public function syncSafely(User $user): bool
    {
        if (!$this->isConfigured() || !$this->shouldSync($user)) {
            return true;
        }

        return $this->syncAndRecord($user)->succeeded();
    }

    /**
     * Syncs without throwing: a failure is in the result, and (unless it's a dry run) recorded on the user.
     *
     * One sync per member at a time: prevents theoretical conflicts that would prevent unique
     */
    public function syncAndRecord(User $user, bool $dryRun = false): SyncResult
    {
        if ($dryRun) {
            return $this->syncAndRecordNow($user, true);
        }

        try {
            return Cache::lock('eboekhouden-sync:' . $user->id, self::SYNC_LOCK_SECONDS)
                ->block($this->syncLockWait, fn () => $this->syncAndRecordNow($user, false));
        } catch (LockTimeoutException) {
            // not recorded on the user: the other sync records its own result
            Log::warning("e-Boekhouden sync of user {$user->id} skipped, another sync of this member was still running");
            return SyncResult::failed('Another sync of this member is still running, try again in a minute');
        }
    }

    private function syncAndRecordNow(User $user, bool $dryRun): SyncResult
    {
        try {
            // If a member returned, first reactivate before running the sync
            $reactivate = $user->eboekhouden_deactivated_at !== null && $this->shouldSync($user);
            if ($reactivate && !$dryRun) {
                try {
                    $this->reactivate($user);
                } catch (Throwable $e) {
                    throw new RuntimeException('Reactivating the relation failed: ' . self::errorMessage($e), previous: $e);
                }
            }

            $result = $this->syncRelation($user, $dryRun);
            Cache::forget(self::connectionCacheKey()); // e-Boekhouden answered, an old warning is outdated
            if (!$dryRun) {
                $user->forceFill([
                    'eboekhouden_sync_error' => null,
                    'eboekhouden_contact_removed_at' => null,
                    'eboekhouden_anonymised_at' => null,
                ])->saveQuietly();
            }
            return $reactivate ? $result->withReactivated() : $result;
        } catch (Throwable $e) {
            $message = self::errorMessage($e);
            if (!$dryRun) {
                Log::error("e-Boekhouden sync of user {$user->id} failed: $message");
                $user->forceFill(['eboekhouden_sync_error' => mb_substr($message, 0, 1000)])->saveQuietly();
            }
            return SyncResult::failed($message);
        }
    }

    private static function errorMessage(Throwable $e): string
    {
        if (!$e instanceof RequestException) {
            return $e->getMessage();
        }
        $body = trim($e->response->body());
        return $body !== '' ? $body : "e-Boekhouden answered HTTP {$e->response->status()} without a message";
    }

    // Allows dryrun: the result is what would have happened, with the relation that was found (for a link)
    public function syncRelation(User $user, bool $dryRun = false): SyncResult
    {
        [$relation, $foundBy] = $user->eboekhouden_id
            ? [$this->api->get("/v1/relation/{$user->eboekhouden_id}")->all(), null]
            : $this->findExistingRelation($user);

        if ($relation === null) {
            $data = $this->ownedFields($user) + $this->mandateFields($user, null) + $this->newRelationFields($user);
            $this->assertLengths($data);
            if ($dryRun) {
                return new SyncResult('create');
            }
            $created = $this->api->post('/v1/relation', $data);
            $this->link($user, $created['id']);
            return new SyncResult('create');
        }

        $linking = !$user->eboekhouden_id;
        if ($linking) {
            $other = User::withTrashed()->where('eboekhouden_id', $relation['id'])->whereKeyNot($user->id)->first();
            if ($other) {
                $foundBy = ($relation['code'] ?? null) === self::relationCode($user) ? 'its code' : 'this email address';
                throw new AmbiguousRelationException(
                    "The relation {$relation['code']} in e-Boekhouden (found by $foundBy) is already linked to {$other->getName()} (user {$other->id})"
                );
            }
            // linking overwrites the relation's name, address, IBAN and mandate: by email only when it is (most likely)
            // the same person, not e.g. a parent's relation with the family email address or a business relation
            if ($foundBy === 'email' && !self::samePerson($user, $relation)) {
                throw new AmbiguousRelationException(sprintf(
                    'The relation %s "%s" in e-Boekhouden has the email address %s, but it is not clearly this member '
                    . '(another name, or only an initial without the same IBAN or address), so it was not linked. '
                    . 'If it is this member, set its code to %s in e-Boekhouden and sync again; if not, create a relation for this member by hand with that code (it is found by code first).',
                    $relation['code'] ?? '?', $relation['name'] ?? '', $user->email, self::relationCode($user),
                ));
            }
        }
        $changes = $this->changes($this->ownedFields($user), $relation) + $this->mandateFields($user, $relation);
        $result = new SyncResult($linking ? 'link' : ($changes ? 'update' : 'unchanged'), $relation);
        if ($dryRun) {
            return $result;
        }
        if ($linking) {
            $this->link($user, $relation['id']);
        }
        if ($changes) {
            $this->writeRelation($relation, $changes);
        }

        return $result;
    }

    /** @return array{0: ?array, 1: ?string} the relation (null: none) and how it was found: code or email */
    private function findExistingRelation(User $user): array
    {
        $code = self::relationCode($user);
        $byCode = collect($this->api->get('/v1/relation?' . http_build_query(['code' => $code]))->get('items', []))
            ->filter(fn ($relation) => ($relation['code'] ?? null) === $code);
        if ($byCode->isNotEmpty()) {
            return [$this->api->get("/v1/relation/{$byCode->first()['id']}")->all(), 'code'];
        }

        if (!$user->email) {
            return [null, null];
        }
        $byEmail = collect($this->api->get('/v1/relation?' . http_build_query(['email' => $user->email]))->get('items', []));
        if ($byEmail->count() > 1) {
            // Should never happen, but it stays user data so you never know.
            throw new AmbiguousRelationException(
                "{$byEmail->count()} relations in e-Boekhouden have the email address {$user->email}, link the right one by hand"
            );
        }

        return $byEmail->isNotEmpty()
            ? [$this->api->get("/v1/relation/{$byEmail->first()['id']}")->all(), 'email']
            : [null, null];
    }

    /**
     * Whether a relation found by email address is this member, so it may be linked and overwritten.
     *
     * The name must have all words of the last name, written in any of the usual ways ("Piet Jansen", "Jansen, Piet").
     * With the full first name that's enough. With only its initial ("Jansen, P.", "P.J. Jansen") it isn't: a parent
     * with the family email address can have the same initial, so then the IBAN or the postcode and house number must
     * match too.
     */
    public static function samePerson(User $user, array $relation): bool
    {
        $words = fn (?string $text) => array_values(array_filter(
            preg_split('/[^a-z0-9]+/', strtolower(Str::ascii((string) $text))),
            fn (string $word) => $word !== '',
        ));
        $name = $words($relation['name'] ?? '');
        $last = $words($user->lastname);
        $first = $words($user->firstname);
        if (!$last || !$first || array_diff($last, $name)) {
            return false;
        }
        if (in_array($first[0], $name, true)) {
            return true;
        }
        if (!in_array($first[0][0], $name, true)) {
            return false;
        }

        $iban = User::normalizeIban($user->IBAN);
        $sameIban = $iban && $iban === User::normalizeIban($relation['iban'] ?? null);
        $postcode = fn (?string $code) => strtoupper(preg_replace('/\s+/', '', (string) $code));
        $houseNumber = strtolower(preg_replace('/\s+/', '', (string) $user->houseNumber));
        $samePostcode = $postcode($user->zipcode) !== '' && $postcode($user->zipcode) === $postcode($relation['postalCode'] ?? null);
        // the house number as a whole word of the address: "Kerkstraat 3" has 3, but not 30
        $sameHouseNumber = $houseNumber !== '' && preg_match(
            '/(^|\s)' . preg_quote($houseNumber, '/') . '($|\s)/',
            strtolower(preg_replace('/(\d)\s+([a-z])\b/i', '$1$2', (string) ($relation['address'] ?? ''))),
        );
        return $sameIban || ($samePostcode && $sameHouseNumber);
    }

    /** name eboekhouden => user mapping */
    private function ownedFields(User $user): array
    {
        return [
            'name' => $user->getName(),
            'address' => $user->getAddress(),
            'postalCode' => $user->zipcode,
            'city' => $user->city,
            'country' => $user->country,
            'phoneNumber' => $user->phonenumber,
            'emailAddress' => $user->email,
            'emailAddressInvoice' => $user->email,
            'emailAddressReminder' => $user->email,
            'iban' => $user->IBAN,
            'mandate' => (bool) $user->incasso,
        ];
    }

    private function newRelationFields(User $user): array
    {
        return [
            'type' => 'P',
            'code' => self::relationCode($user),
            'termOfPayment' => 21,
            'note' => $this->noteLine('created'),
        ];
    }

    private function mandateFields(User $user, ?array $relation): array
    {
        if (!$user->incasso) {
            return [];
        }
        $hasMandate = (bool) ($relation['mandate'] ?? false);
        $fields = [];
        if (!$hasMandate || empty($relation['mandateType'])) {
            $fields['mandateType'] = 'D'; // continuous (recurring), not a one-time collection
        }
        if (!$hasMandate || empty($relation['mandateSignedDate'])) {
            // when the member turned on incasso (for members from before it was stored: when they signed up)
            $fields['mandateSignedDate'] = ($user->incasso_signed_at ?? $user->created_at)?->format('Y-m-d');
        }
        return array_filter($fields, fn ($value) => $value !== null);
    }

    private function changes(array $owned, array $relation): array
    {
        return array_filter($owned, function ($value, $field) use ($relation) {
            $current = $relation[$field] ?? null;
            return is_bool($value) ? $value !== (bool) $current : (string) $value !== (string) $current;
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** Dont update what hasn't changed, plus add the note */
    private function writeRelation(array $relation, array $changes, string $what = 'updated'): void
    {
        $data = array_filter(
            array_intersect_key($relation, array_flip(self::WRITABLE_FIELDS)),
            fn ($value) => $value !== null,
        );
        $data = array_merge($data, $changes, ['note' => $this->withNoteLine($relation['note'] ?? '', $what)]);
        $this->assertLengths($data);

        $this->api->patch("/v1/relation/{$relation['id']}", $data);
    }

    public function deactivate(User $user): void
    {
        $this->setInactive($user, true);
        $user->forceFill(['eboekhouden_deactivated_at' => now()])->saveQuietly();
    }

    public function reactivate(User $user): void
    {
        $this->setInactive($user, false);
        $user->forceFill(['eboekhouden_deactivated_at' => null])->saveQuietly();
    }

    private function setInactive(User $user, bool $inactive): void
    {
        if (!$user->eboekhouden_id) {
            throw new RuntimeException("{$user->getName()} is not linked to a relation in e-Boekhouden");
        }
        $relation = $this->api->get("/v1/relation/{$user->eboekhouden_id}")->all();
        if ((bool) ($relation['inactive'] ?? false) !== $inactive) {
            $this->writeRelation($relation, ['inactive' => $inactive]);
        }
    }

    /**
     * Removes the contact details after OLD_USER_SAVE_PERIODE (2 years default), keeping what the bookkeeping needs
     * (name, address, IBAN) until the retention period has passed (default 7 years).
     */
    public function removeContactDetails(User $user): void
    {
        $relation = $this->oldMemberRelation($user);
        // the mandate type can't be cleared (e-Boekhouden only accepts E or D), it says nothing about the member
        $this->writeRelation($relation, array_fill_keys(self::CONTACT_FIELDS, null)
            + ['mandate' => false, 'mandateSignedDate' => null], 'contact details removed');
        $user->forceFill(['eboekhouden_contact_removed_at' => now()])->saveQuietly();
    }

    /**
     * After RETENTION_YEARS (7) anonymize the data for privacy purposes.
     */
    public function anonymise(User $user): void
    {
        $relation = $this->oldMemberRelation($user);
        // of the note only the website's history stays: the treasurer's text can be about the member
        $relation['note'] = implode("\n", preg_grep('/^\[esac\.nl\] /', preg_split('/\R/', $relation['note'] ?? '')));
        $this->writeRelation($relation, ['name' => "Former member {$relation['code']}"]
            + array_fill_keys([...self::CONTACT_FIELDS, ...self::ADMINISTRATION_FIELDS, ...self::OTHER_PERSONAL_FIELDS], null)
            + ['mandate' => false, 'mandateSignedDate' => null], 'anonymised');
        $user->forceFill([
            'eboekhouden_contact_removed_at' => $user->eboekhouden_contact_removed_at ?? now(),
            'eboekhouden_anonymised_at' => now(),
        ])->saveQuietly();
    }

    /** @return int[] the ids of the relations with an outstanding (debtor) invoice */
    public function relationsWithOutstandingInvoices(): array
    {
        return $this->allItems('/v1/mutation/invoice/outstanding', ['credDeb' => 'D'])
            ->pluck('relationId')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function lastInvoiceDate(int $relationId): ?Carbon
    {
        $last = $this->allItems('/v1/invoice', ['relationId' => $relationId])->max('date');
        return $last ? Carbon::parse($last) : null;
    }

    private function allItems(string $path, array $query): Collection
    {
        $limit = 2000; // the maximum of the API
        $items = collect();
        for ($offset = 0; ; $offset += $limit) {
            $page = $this->api->get($path . '?' . http_build_query($query + ['limit' => $limit, 'offset' => $offset]))->get('items', []);
            $items = $items->concat($page);
            if (count($page) < $limit) {
                return $items;
            }
        }
    }

    private function oldMemberRelation(User $user): array
    {
        if (!$user->isOldMember() || !$user->eboekhouden_id) {
            throw new RuntimeException("{$user->getName()} is not a former member with a relation in e-Boekhouden");
        }
        return $this->api->get("/v1/relation/{$user->eboekhouden_id}")->all();
    }

    private function link(User $user, int $relationId): void
    {
        try {
            // quietly: this runs while syncing a save of the user, it must not trigger another sync
            $user->forceFill(['eboekhouden_id' => $relationId])->saveQuietly();
        } catch (UniqueConstraintViolationException) {
            // another sync linked it to someone else between the check in syncRelation and now
            $user->eboekhouden_id = $user->getOriginal('eboekhouden_id');
            $other = User::withTrashed()->where('eboekhouden_id', $relationId)->whereKeyNot($user->id)->first();
            throw new AmbiguousRelationException(sprintf(
                'The relation (id %d) in e-Boekhouden was linked to %s at the same moment, so it was not linked to this member',
                $relationId, $other ? "{$other->getName()} (user {$other->id})" : 'another member',
            ));
        }
    }

    private function noteLine(string $what): string
    {
        return '[esac.nl] ' . ucfirst($what) . ' by the website on ' . now()->format('Y-m-d H:i');
    }

    /** Replaces the website's update line in the note (or adds it), so the note doesn't grow with every sync. */
    private function withNoteLine(string $note, string $what): string
    {
        $line = $this->noteLine($what);
        return $what === 'updated' && preg_match(self::UPDATED_LINE, $note)
            ? preg_replace(self::UPDATED_LINE, $line, $note, 1)
            : ltrim(rtrim($note) . "\n" . $line);
    }

    /** @throws RelationDataTooLongException */
    private function assertLengths(array $data): void
    {
        foreach (self::MAX_LENGTHS as $field => $max) {
            if (isset($data[$field]) && mb_strlen((string) $data[$field]) > $max) {
                throw new RelationDataTooLongException("The $field is longer than the $max characters e-Boekhouden allows");
            }
        }
    }
}
