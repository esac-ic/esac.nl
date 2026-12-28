@extends('layouts.beheer')

@section('title')
{{'Penno export'}}
@endsection

@section('content')
    @if(Session::has('message'))
        <div class="alert alert-success alert-dismissable" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            {{Session::get('message')}}
        </div>
    @endif
    @if ($errors->any())
        <ul class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <li>{{ $error}} </li>
            @endforeach
        </ul>
    @endif

    <div class="card">
        <div class="card-header">
            <h3>Penno export</h3>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('users.pennoMemberExport') }}">
            <div class="form-group">
                <label for="days_ago">Amount of days in the past</label>
                <input type="number" class="form-control" name="days_ago" id="days_ago" value="{{ old('days_ago', 7) }}" required>
            </div>
        </div>
    </div>

    <div class="my-4">
        <button type="submit" class="btn btn-primary">Download</button>
        </form>
        <a class="btn btn-danger btn-close" href="{{ route("users.index") }}">{{'Back'}}</a>
    </div>
@endsection
