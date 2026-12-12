<?php

namespace App\Http\Controllers;

use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Models\User;
use App\Repositories\UserEventLogEntryRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\View\View;
use Throwable;

/**
 * The treasurer's overview of the e-Boekhouden sync:
 * - active members without a relation or with a failed sync, with a retry;
 * - members who left but whose relation is still active, to deactivate when the bookkeeping is done
 *   (e-Boekhouden can't delete relations, and leaving doesn't deactivate by itself);
 * - recently deactivated relations, to undo a mistake.
 */
class EboekhoudenController extends Controller
{
    /**
     * At most this many relations are deactivated per click: every one is a few API calls, all within this request.
     * TODO: once there is a queue worker (#599), deactivate in a job per member and drop the cap. A failure then has to
     *       be stored and shown on this page, it can't be flashed back after the click.
     */
    public const MAX_DEACTIVATE = 50;

    public function __construct(
        private readonly EboekhoudenFacade $eboekhouden,
        private readonly UserEventLogEntryRepository $log,
    ) {
        $this->middleware('auth');
        $this->middleware('authorize:' . Config::get('constants.Administrator'));
    }

    public function index(): View
    {
        $active = User::query()->whereNull('pending_user')->whereNull('lid_af');

        return view('beheer.eboekhouden.index', [
            'configured' => $this->eboekhouden->isConfigured(),
            'connectionProblem' => $this->eboekhouden->connectionProblem(),
            'notSynced' => (clone $active)
                ->where(fn ($query) => $query->whereNull('eboekhouden_id')->orWhereNotNull('eboekhouden_sync_error'))
                ->orderBy('lastname')->get(),
            'syncedCount' => (clone $active)->whereNotNull('eboekhouden_id')->whereNull('eboekhouden_sync_error')->count(),
            'leavers' => User::query()->whereNotNull('lid_af')->whereNotNull('eboekhouden_id')
                ->whereNull('eboekhouden_deactivated_at')->orderBy('lid_af')->get(),
            'deactivated' => User::query()->whereNotNull('eboekhouden_deactivated_at')
                ->where('eboekhouden_deactivated_at', '>', now()->subDays(90))
                ->orderByDesc('eboekhouden_deactivated_at')->get(),
            'maxDeactivate' => self::MAX_DEACTIVATE,
        ]);
    }

    public function sync(User $user): RedirectResponse
    {
        if (!$this->eboekhouden->shouldSync($user)) {
            return back()->with('error', "{$user->getName()} is not an active member, only active members are synced.");
        }
        $result = $this->eboekhouden->syncAndRecord($user);

        return !$result->succeeded()
            ? back()->with('error', "Syncing {$user->getName()} failed: {$result->error}")
            : back()->with('message', "{$user->getName()}: " . ['create' => 'relation created', 'link' => 'linked to the existing relation', 'update' => 'relation updated', 'unchanged' => 'already up to date'][$result->action]);
    }

    public function deactivate(Request $request): RedirectResponse
    {
        $request->validate([
            'users' => ['required', 'array', 'max:' . self::MAX_DEACTIVATE],
            'users.*' => ['integer'],
            'confirm' => ['required', 'integer'],
        ]);
        $users = User::query()->whereIn('id', $request->input('users'))->get();

        // the number typed in the confirmation must match the selection, against a click on the wrong button
        if ((int) $request->input('confirm') !== $users->count()) {
            return back()->with('error', "Type the number of selected members ({$users->count()}) to confirm, nothing was deactivated.");
        }

        $done = [];
        $failed = [];
        foreach ($users as $user) {
            if (!$user->isOldMember()) {
                $failed[] = "{$user->getName()} (still a member)";
                continue;
            }
            try {
                $this->eboekhouden->deactivate($user);
                $done[] = $user->getName();
                $this->logAction('EboekhoudenRelationDeactivated', $user, 'deactivated in e-Boekhouden');
            } catch (Throwable $e) {
                $failed[] = "{$user->getName()} ({$e->getMessage()})";
            }
        }

        $response = back();
        if ($done) {
            $response = $response->with('message', 'Deactivated in e-Boekhouden: ' . implode(', ', $done));
        }
        if ($failed) {
            $response = $response->with('error', 'Not deactivated: ' . implode('; ', $failed));
        }
        return $response;
    }

    public function reactivate(User $user): RedirectResponse
    {
        try {
            $this->eboekhouden->reactivate($user);
        } catch (Throwable $e) {
            return back()->with('error', "Reactivating {$user->getName()} failed: {$e->getMessage()}");
        }
        $this->logAction('EboekhoudenRelationReactivated', $user, 'reactivated in e-Boekhouden');

        return back()->with('message', "{$user->getName()} is active in e-Boekhouden again.");
    }

    private function logAction(string $type, User $user, string $what): void
    {
        $this->log->create([
            'event_type' => $type,
            'event_details' => "{$user->getName()} was $what by " . Auth::user()->getName(),
            'user_id' => $user->id,
        ]);
    }
}
