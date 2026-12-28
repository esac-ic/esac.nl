<?php

namespace App\Models;

use App\Events\MemberBecameOldMember;
use App\Events\OldMemberBecameMember;
use App\Events\PendingUserApproved;
use App\Events\PendingUserRemoved;
use App\Events\MemberDetailsChanged;
use App\Models\ApplicationForm\ApplicationResponse;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class User extends Authenticatable
{
    use Notifiable, HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'email',
        'password',
        'firstname',
        'preposition',
        'lastname',
        'street',
        'houseNumber',
        'city',
        'zipcode',
        'country',
        'phonenumber',
        'phonenumber_alt',
        'emergencyNumber',
        'emergencyHouseNumber',
        'emergencystreet',
        'emergencycity',
        'emergencyzipcode',
        'emergencycountry',
        'emergencyname',
        'emergencyrelation',
        'birthDay',
        'kind_of_member',
        'IBAN',
        'incasso',
        'remark',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * All possible member types.
     * use trans('key') for nicely formatted string
     *
     * @var array
     */
    public const KINDS_OF_MEMBER = [
        "member",
        "extraordinary_member",
        "reunist",
        "honorary_member",
        "member_of_merit",
        "trainer",
        "relationship",
    ];

    protected $casts = [
        'birthDay' => 'date',
        'incasso_signed_at' => 'date',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class);
    }

    public function certificates(): BelongsToMany
    {
        return $this->belongsToMany(Certificate::class)
            ->withTimestamps();
    }
    public function applicationResponses(): HasMany
    {
        return $this->hasMany(ApplicationResponse::class);
    }

    public static function normalizeIban(?string $iban): ?string
    {
        if ($iban === null) {
            return null;
        }
        // null only for broken UTF-8: then nothing usable is left, and the IBAN rules refuse it
        $withoutSpaces = preg_replace('/[\s\x{00A0}\x{2007}\x{202F}]+/u', '', $iban) ?? '';
        return strtoupper($withoutSpaces);
    }

    protected function IBAN(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => self::normalizeIban($value),
        );
    }

    /**
     * Format birthday
     *
     * @return Attribute formatted birthday model attribute
     */
    public function birthDayFormatted(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->birthDay->format('d-m-Y'),
        );
    }

    public function hasRole(...$roles): bool
    {
        foreach ($roles as $rol) {
            if ($this->roles->contains($rol)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns a string of the certificate abbreviations in the format "abbr, abbr, ..."
     * @return string
     */
    public function getCertificationsAbbreviations(): string
    {
        $abbreviations = [];
        foreach ($this->certificates as $certificate) {
            $abbreviations[] = $certificate->abbreviation;
        }
        return implode(', ', $abbreviations);
    }

    /**
     * Checks if a user has role like admin or content administrator
     * @return bool
     */
    public function hasBackendRights(): bool
    {
        return count($this->roles) > 0;
    }

    /**
     * Returns the name in the format "firstname preposition lastname".
     * @return string
     */
    public function getName(): string
    {
        $nameParts = [
            $this->firstname,
            $this->preposition,
            $this->lastname,
        ];

        return implode(' ', array_filter($nameParts));
    }

    /**
     * Returns the address of the user in the format "street house number".
     * @return string
     */
    public function getAddress(): string
    {
        return "{$this->street} {$this->houseNumber}";
    }

    public function isOldMember(): bool
    {
        return $this->lid_af !== null;
    }

    public function isPendingMember(): bool
    {
        return $this->pending_user !== null;
    }

    public function isActiveMember(): bool
    {
        return ($this->lid_af === null && $this->pending_user === null);
    }

    /**
     * Makes a member an inactive/old member.
     * Dispatches a MemberBecameOldMember event.
     *
     * @return void
     */
    public function removeAsActiveMember(): void
    {
        $this->lid_af = Carbon::now();
        $this->save();

        $this->roles()->detach();

        if (Auth::user()->id === $this->id) {
            Auth::logout();
        }

        MemberBecameOldMember::dispatch($this);
    }

    /**
     * Makes a member active.
     * Dispatches an OldMemberBecameMember event
     *
     * @return bool True if operation succeeded
     */
    public function makeActiveMember(): bool
    {
        if (!$this->email || $this->isActiveMember()) { //don't do anything if the member is already active or doesn't have an email address
            if ($this->isActiveMember()) \Log::notice("User " . $this->getName() . " was attempted to made active, but is already active");
            if (!$this->email) \Log::notice("User " . $this->getName() . " was attempted to made active, but doesn't have an email address");
            return false;
        }

        DB::transaction(function () {
            $this->lid_af = null;
            $this->save();
            OldMemberBecameMember::dispatch($this);
        });
        return true;
    }

    /**
     * Approves a pending member as a member.
     * Dispatches a PendingUserApproved event.
     * @return void
     */
    public function approveAsPendingMember(): void
    {
        $this->pending_user = null;
        $this->save();
        PendingUserApproved::dispatch($this);
    }

    /**
     * Removes a pending member.
     * Dispatches a PendingUserRemovedEvent
     *
     * @return void
     * @throws RuntimeException when called on a non-pending member
     */
    public function removeAsPendingMember(): void
    {
        if (! $this->isPendingMember()) {
            throw new RuntimeException("User is not a pending member.");
        }
        PendingUserRemoved::dispatch($this, $this->getName());
        $this->delete();
    }

    public const EBOEKHOUDEN_FIELDS = [
        'firstname', 'preposition', 'lastname', 'street', 'houseNumber', 'zipcode', 'city', 'country',
        'phonenumber', 'email', 'IBAN', 'incasso',
    ];

    protected static function booted(): void
    {
        // the date the member signed the direct debit mandate (by turning on incasso), e-Boekhouden needs it
        static::saving(function (User $user) {
            if (!$user->exists || (bool) $user->incasso !== (bool) $user->getOriginal('incasso')) {
                $user->incasso_signed_at = $user->incasso ? now() : null;
            }
        });
        static::created(fn (User $user) => MemberDetailsChanged::dispatch($user, [], Auth::id()));
        static::updated(function (User $user) {
            if ($user->wasChanged(self::EBOEKHOUDEN_FIELDS)) {
                $changed = array_values(array_intersect(self::EBOEKHOUDEN_FIELDS, array_keys($user->getChanges())));
                MemberDetailsChanged::dispatch($user, $changed, Auth::id());
            }
        });
    }

}
