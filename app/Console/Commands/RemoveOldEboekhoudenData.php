<?php

namespace App\Console\Commands;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Removes the personal data of former members from e-Boekhouden, following the privacy policy:
 * - two years after leaving (with their data on the website, see remove:oldUsers): the contact details and the mandate;
 * - seven years after the end of the year of the last booking (the legal retention period): the rest, including
 *   the address and IBAN. e-Boekhouden can't delete relations, the relation keeps its code.
 * Nothing is removed from a relation with an outstanding invoice. Shows what it would do unless --apply is given.
 */
class RemoveOldEboekhoudenData extends Command
{
    protected $signature = 'eboekhouden:remove-old-data
                            {--apply : remove the data, without it only shows what would be removed}';

    protected $description = 'Remove the personal data of former members from e-Boekhouden (privacy policy)';

    public function handle(EboekhoudenFacade $eboekhouden): int
    {
        if (!$eboekhouden->isConfigured()) {
            $this->error('EBOEKHOUDEN_API_TOKEN is not set.');
            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $users = User::withTrashed()
            ->whereNotNull('lid_af')
            ->whereNotNull('eboekhouden_id')
            ->whereNull('eboekhouden_anonymised_at')
            ->whereDate('lid_af', '<', now()->subYears(config('custom.old_users_save_period')))
            ->orderBy('id')
            ->get();
        if ($users->isEmpty()) {
            $this->info('No former members with data to remove from e-Boekhouden.');
            return self::SUCCESS;
        }
        $outstanding = $eboekhouden->relationsWithOutstandingInvoices();

        $counts = [];
        foreach ($users as $user) {
            try {
                if (in_array((int) $user->eboekhouden_id, $outstanding, true)) {
                    $action = 'skipped';
                    $reason = 'has an outstanding invoice';
                } else {
                    [$action, $reason] = $this->whatToRemove($eboekhouden, $user);
                    if ($action === null) {
                        continue;
                    }
                    if ($apply) {
                        $action === 'anonymise'
                            ? $eboekhouden->anonymise($user)
                            : $eboekhouden->removeContactDetails($user);
                    }
                }
            } catch (Throwable $e) {
                $action = 'error';
                $reason = $e->getMessage();
                if ($apply) {
                    Log::error("Removing the e-Boekhouden data of user {$user->id} failed: $reason");
                }
            }
            $counts[$action] = ($counts[$action] ?? 0) + 1;
            $this->line(sprintf('%-15s %5d  %s (left %s, relation %d): %s', $action, $user->id, $user->getName(),
                Carbon::parse($user->lid_af)->format('Y-m-d'), $user->eboekhouden_id, $reason));
        }

        $this->info(($apply ? 'Done: ' : 'Would do: ') . (collect($counts)->map(fn ($count, $action) => "$count $action")->implode(', ') ?: 'nothing'));
        if (!$apply) {
            $this->warn('Nothing was changed, run again with --apply to remove the data. It can not be undone.');
        }

        return ($counts['error'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{0: ?string, 1: string} anonymise, remove-contact or null (nothing to do yet), and why */
    private function whatToRemove(EboekhoudenFacade $eboekhouden, User $user): array
    {
        // the retention period runs from the end of the year of the last booking: the year they left, or a later
        // invoice (payments can't be looked up per relation, a payment is booked around its invoice)
        $year = Carbon::parse($user->lid_af)->year;
        if ($year + EboekhoudenFacade::RETENTION_YEARS < now()->year) {
            $year = max($year, $eboekhouden->lastInvoiceDate($user->eboekhouden_id)?->year ?? 0);
            if ($year + EboekhoudenFacade::RETENTION_YEARS < now()->year) {
                return ['anonymise', "retention period of the bookkeeping from $year has passed"];
            }
        }
        if (!$user->eboekhouden_contact_removed_at) {
            return ['remove-contact', 'left more than ' . config('custom.old_users_save_period') . ' years ago'];
        }
        return [null, ''];
    }
}
