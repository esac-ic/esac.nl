<?php

namespace App\Listeners;

use App\Events\MemberDetailsChanged;
use App\Models\User;
use App\Repositories\UserEventLogEntryRepository;
use Illuminate\Contracts\Queue\ShouldQueue;


class LogMemberDetailsChanged implements ShouldQueue
{
    private const LABELS = [
        'firstname' => 'first name', 'preposition' => 'preposition', 'lastname' => 'last name',
        'street' => 'address', 'houseNumber' => 'address', 'zipcode' => 'postal code', 'city' => 'city',
        'country' => 'country', 'phonenumber' => 'phone number', 'email' => 'email address', 'IBAN' => 'IBAN',
    ];

    public function __construct(private readonly UserEventLogEntryRepository $logEntryRepository)
    {
    }

    public function handle(MemberDetailsChanged $event): void
    {
        // a new user: that's not a change of details (sign-ups are logged by PendingUserCreated)
        if (!$event->changedFields) {
            return;
        }

        $changes = collect($event->changedFields)
            ->map(fn (string $field) => $field === 'incasso'
                ? ($event->user->incasso ? 'incasso turned on' : 'incasso turned off')
                : self::LABELS[$field] ?? $field)
            ->unique()
            ->implode(', ');

        $this->logEntryRepository->create([
            // a fixed name: the log is filtered on it, renaming the class must not change it for new entries
            'event_type' => 'MemberDetailsChanged',
            'event_details' => "Details of {$event->user->getName()} changed: $changes" . $this->by($event),
            'user_id' => $event->user->id,
        ]);
    }

    private function by(MemberDetailsChanged $event): string
    {
        if ($event->changedBy === null) {
            return '';
        }
        if ($event->changedBy === $event->user->id) {
            return ' (by themselves)';
        }
        $by = User::withTrashed()->find($event->changedBy);
        return $by ? " (by {$by->getName()})" : '';
    }
}
