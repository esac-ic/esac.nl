<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MemberDetailsChanged implements LoggableUserEventInterface
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param string[] $changedFields the changed fields of User::EBOEKHOUDEN_FIELDS, empty when the user was created
     * @param ?int $changedBy the id of the logged-in user who made the change, null when nobody was logged in
     */
    public function __construct(public User $user, public array $changedFields = [], public ?int $changedBy = null)
    {
        //
    }
}
