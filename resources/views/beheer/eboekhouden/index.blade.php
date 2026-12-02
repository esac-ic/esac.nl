@extends('layouts.beheer')

@section('title')
{{'e-Boekhouden'}}
@endsection

@section('content')
    @foreach (['message' => 'success', 'error' => 'danger'] as $key => $type)
        @if(Session::has($key))
            <div class="alert alert-{{ $type }} alert-dismissible fade show" role="alert">
                {{ Session::get($key) }}
                <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
        @endif
    @endforeach
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <h1>{{'e-Boekhouden'}}</h1>
    @unless($configured)
        <div class="alert alert-warning">EBOEKHOUDEN_API_TOKEN is not set, nothing is synced.</div>
    @endunless
    @if($connectionProblem)
        <div class="alert alert-danger">{{ $connectionProblem }}</div>
    @endif
    <p>
        New members get a relation in e-Boekhouden when they are approved, changes to their details are synced.
        Members who leave keep their relation until you deactivate it below. e-Boekhouden can't delete relations,
        a deactivated relation can be made active again.
    </p>

    <h2 class="h4 mt-4">Not in e-Boekhouden or sync failed ({{ $notSynced->count() }})</h2>
    <p class="small text-muted">
        Normally empty: new members get their relation in e-Boekhouden by themselves when they are approved, and
        changes are synced straight away. A member only shows up here when that failed, for example because
        e-Boekhouden couldn't be reached. Sync retries it.
    </p>
    @if($notSynced->isEmpty())
        <p class="text-muted">Empty, as it should be: all {{ $syncedCount }} active members are in e-Boekhouden.</p>
    @else
        <table class="table table-sm table-striped">
            <thead><tr><th>Name</th><th>Email</th><th>Problem</th><th></th></tr></thead>
            <tbody>
            @foreach($notSynced as $user)
                <tr>
                    <td><a href="{{ route('users.show', $user) }}">{{ $user->getName() }}</a></td>
                    <td>{{ $user->email }}</td>
                    <td class="small">{{ $user->eboekhouden_sync_error ?? 'No relation in e-Boekhouden yet' }}</td>
                    <td>
                        <form method="POST" action="{{ route('eboekhouden.sync', $user) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-primary" @disabled(!$configured)>Sync</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="small text-muted">
            For many members at once, ask the IC to run the command to sync everyone: <code>php artisan eboekhouden:sync</code>
        </p>
    @endif

    <h2 class="h4 mt-4">Left, still active in e-Boekhouden ({{ $leavers->count() }})</h2>
    @if($leavers->isEmpty())
        <p class="text-muted">Nobody to deactivate.</p>
    @else
        <form method="POST" action="{{ route('eboekhouden.deactivate') }}" id="deactivate-form">
            @csrf
            <table class="table table-sm table-striped">
                <thead><tr><th><input type="checkbox" id="select-all" title="Select all"></th><th>Name</th><th>Left on</th><th>Email</th></tr></thead>
                <tbody>
                @foreach($leavers as $user)
                    <tr>
                        <td><input type="checkbox" name="users[]" value="{{ $user->id }}" class="leaver"></td>
                        <td><a href="{{ route('users.show', $user) }}">{{ $user->getName() }}</a></td>
                        <td>{{ \Carbon\Carbon::parse($user->lid_af)->format('d-m-Y') }}</td>
                        <td>{{ $user->email }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="form-inline">
                <label class="mr-2" for="confirm">Type the number of selected members to confirm</label>
                <input type="number" min="1" max="{{ $maxDeactivate }}" name="confirm" id="confirm" class="form-control form-control-sm mr-2" style="width: 6em" required>
                <button type="submit" class="btn btn-sm btn-danger" @disabled(!$configured)>Deactivate selected in e-Boekhouden</button>
                <span class="small text-muted ml-2">(at most {{ $maxDeactivate }} at a time)</span>
            </div>
        </form>
    @endif

    <h2 class="h4 mt-4">Deactivated in the last 90 days ({{ $deactivated->count() }})</h2>
    @if($deactivated->isEmpty())
        <p class="text-muted">None.</p>
    @else
        <table class="table table-sm table-striped">
            <thead><tr><th>Name</th><th>Deactivated on</th><th></th></tr></thead>
            <tbody>
            @foreach($deactivated as $user)
                <tr>
                    <td><a href="{{ route('users.show', $user) }}">{{ $user->getName() }}</a></td>
                    <td>{{ \Carbon\Carbon::parse($user->eboekhouden_deactivated_at)->format('d-m-Y H:i') }}</td>
                    <td>
                        <form method="POST" action="{{ route('eboekhouden.reactivate', $user) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary" @disabled(!$configured)>Make active again</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection

@push('scripts')
    <script type="module">
        $('#select-all').on('change', function () {
            $('.leaver').prop('checked', this.checked);
        });
    </script>
@endpush
