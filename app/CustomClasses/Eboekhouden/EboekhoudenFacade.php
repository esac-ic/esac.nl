<?php

namespace App\CustomClasses\Eboekhouden;

use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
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

    /** A note when it was changes last (only saves the last change, so it doesnt keep growing) "[esac.nl] <What> by the website on <Y-m-d H:i>" */
    private const NOTE_LINE = '/^\[esac\.nl\][^\n]*$/m';

    public function __construct(private readonly Eboekhouden $api)
    {
    }

    public function isConfigured(): bool
    {
        return (string) config('eboekhouden.api_token') !== '';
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
     * Syncs the member and records the result on the user (eboekhouden_synced_at / eboekhouden_sync_error),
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

    /** Syncs without throwing: a failure is in the result, and (unless it's a dry run) recorded on the user. */
    public function syncAndRecord(User $user, bool $dryRun = false): SyncResult
    {
        try {
            // If a member returned, first reactivate before running the sync
            if (!$dryRun && $user->eboekhouden_deactivated_at !== null && $this->shouldSync($user)) {
                try {
                    $this->reactivate($user);
                } catch (Throwable $e) {
                    throw new RuntimeException('Reactivating the relation failed: '
                        . ($e instanceof RequestException ? $e->response->body() : $e->getMessage()), previous: $e);
                }
            }

            $result = $this->syncRelation($user, $dryRun);
            if (!$dryRun) {
                $user->forceFill(['eboekhouden_synced_at' => now(), 'eboekhouden_sync_error' => null])->saveQuietly();
            }
            return $result;
        } catch (Throwable $e) {
            $message = $e instanceof RequestException ? $e->response->body() : $e->getMessage();
            if (!$dryRun) {
                Log::error("e-Boekhouden sync of user {$user->id} failed: $message");
                $user->forceFill(['eboekhouden_sync_error' => mb_substr($message, 0, 1000)])->saveQuietly();
            }
            return SyncResult::failed($message);
        }
    }

    // Allows dryrun: the result is what would have happened, with the relation that was found (for a link)
    public function syncRelation(User $user, bool $dryRun = false): SyncResult
    {
        $relation = $user->eboekhouden_id
            ? $this->api->get("/v1/relation/{$user->eboekhouden_id}")->all()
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
                throw new AmbiguousRelationException(
                    "The relation {$relation['code']} in e-Boekhouden with this email address is already linked to {$other->getName()} (user {$other->id})"
                );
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

    private function findExistingRelation(User $user): ?array
    {
        $code = self::relationCode($user);
        $byCode = collect($this->api->get('/v1/relation?' . http_build_query(['code' => $code]))->get('items', []))
            ->filter(fn ($relation) => ($relation['code'] ?? null) === $code);
        if ($byCode->isNotEmpty()) {
            return $this->api->get("/v1/relation/{$byCode->first()['id']}")->all();
        }

        if (!$user->email) {
            return null;
        }
        $byEmail = collect($this->api->get('/v1/relation?' . http_build_query(['email' => $user->email]))->get('items', []));
        if ($byEmail->count() > 1) {
            // Should never happen, but it stays user data so you never know.
            throw new AmbiguousRelationException(
                "{$byEmail->count()} relations in e-Boekhouden have the email address {$user->email}, link the right one by hand"
            );
        }

        return $byEmail->isNotEmpty() ? $this->api->get("/v1/relation/{$byEmail->first()['id']}")->all() : null;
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
    private function writeRelation(array $relation, array $changes): void
    {
        $data = array_filter(
            array_intersect_key($relation, array_flip(self::WRITABLE_FIELDS)),
            fn ($value) => $value !== null,
        );
        $data = array_merge($data, $changes, ['note' => $this->withNoteLine($relation['note'] ?? '', 'updated')]);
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

    private function link(User $user, int $relationId): void
    {
        // quietly: this runs while syncing a save of the user, it must not trigger another sync
        $user->forceFill(['eboekhouden_id' => $relationId])->saveQuietly();
    }

    private function noteLine(string $what): string
    {
        return '[esac.nl] ' . ucfirst($what) . ' by the website on ' . now()->format('Y-m-d H:i');
    }

    /** Replaces the website's line in the note (or adds it), so the note doesn't grow with every sync. */
    private function withNoteLine(string $note, string $what): string
    {
        $line = $this->noteLine($what);
        return preg_match(self::NOTE_LINE, $note)
            ? preg_replace(self::NOTE_LINE, $line, $note, 1)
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
