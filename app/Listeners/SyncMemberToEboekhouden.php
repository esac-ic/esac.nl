<?php

namespace App\Listeners;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Events\MemberDetailsChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

class SyncMemberToEboekhouden implements ShouldQueue
{
    private EboekhoudenFacade $eboekhouden;

    /**
     * Create the event listener.
     *
     * @param EboekhoudenFacade $eboekhouden
     */
    public function __construct(EboekhoudenFacade $eboekhouden)
    {
        $this->eboekhouden = $eboekhouden;
    }

    /**
     * Handle the event.
     */
    public function handle(MemberDetailsChanged $event): void
    {
        // Dont sync unactive members
        if ($event->changedFields && !$event->user->eboekhouden_id) {
            return;
        }

        // never throws: a failed sync is recorded on the user and shown on the treasurer's page,
        // it must not break saving the member
        $this->eboekhouden->syncSafely($event->user);
    }
}
