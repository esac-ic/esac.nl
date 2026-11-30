<?php

namespace App\Console\Commands;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Models\User;
use Illuminate\Console\Command;

class SyncEboekhouden extends Command
{
    protected $signature = 'eboekhouden:sync
                            {--apply : make the changes, without it only shows what would happen}
                            {--only-linked : only update members already linked to a relation, never create or link (the nightly run)}
                            {--user=* : only these user ids}';

    protected $description = 'Sync the active members to e-Boekhouden (shows what would happen unless --apply is given)';

    public function handle(EboekhoudenFacade $eboekhouden): int
    {
        if (!$eboekhouden->isConfigured()) {
            $this->error('EBOEKHOUDEN_API_TOKEN is not set.');
            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $users = User::query()
            ->whereNull('pending_user')
            ->whereNull('lid_af')
            ->when($this->option('only-linked'), fn ($query) => $query->whereNotNull('eboekhouden_id'))
            ->when($this->option('user'), fn ($query, $ids) => $query->whereIn('id', $ids))
            ->orderBy('id')
            ->get();

        $counts = [];
        $alsoReactivated = 0;
        foreach ($users as $user) {
            $result = $eboekhouden->syncAndRecord($user, !$apply);
            $action = $result->action ?? 'error';

            if ($action === 'unchanged' && $result->reactivated) {
                $action = 'reactivate';
            }
            $counts[$action] = ($counts[$action] ?? 0) + 1;

            $withChange = $result->reactivated && $action !== 'reactivate';
            $alsoReactivated += $withChange ? 1 : 0;
            if ($action !== 'unchanged') {
                // for a link: the existing relation whose name, address and IBAN will be overwritten, check it's the same person
                $relation = $result->relation;
                $match = $action === 'link' && $relation
                    ? sprintf(' -> relation %s "%s" <%s> (id %s)', $relation['code'] ?? '?', $relation['name'] ?? '', $relation['emailAddress'] ?? '', $relation['id'] ?? '?')
                    : '';
                $again = $withChange ? ($apply ? ', made active again' : ', would be made active again') : '';
                $this->line(sprintf('%-10s %5d  %s <%s>%s%s%s', $action, $user->id, $user->getName(), $user->email, $match, $again, $result->error ? ": {$result->error}" : ''));
            }
        }

        $this->info(($apply ? 'Synced ' : 'Would sync ') . $users->count() . ' active members: '
            . collect($counts)->map(fn ($count, $result) => "$count $result")->implode(', ')
            . ($alsoReactivated ? " ($alsoReactivated " . ($apply ? 'also made' : 'would also be made') . ' active again)' : ''));
        if (!$apply) {
            $this->warn('Nothing was changed. Check the list above (create = a new relation, link = an existing relation found by code or email), then run again with --apply.');
        }

        return ($counts['error'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
