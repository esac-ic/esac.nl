<?php

namespace App\Listeners;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Events\OldMemberBecameMember;
use App\Events\PendingUserApproved;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Events\Dispatcher;

/**
 * Unactive members need to be deactivated by the treasurer on the dashboard, once all their expenses are paid
 */
class SyncMembershipToEboekhouden implements ShouldQueue
{
    public function __construct(private readonly EboekhoudenFacade $eboekhouden)
    {
    }

    public function handle(PendingUserApproved|OldMemberBecameMember $event): void
    {
        // never throws: a failed sync is recorded on the user and shown on the treasurer's page
        $this->eboekhouden->syncSafely($event->user);
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            PendingUserApproved::class => 'handle',
            OldMemberBecameMember::class => 'handle',
        ];
    }
}
