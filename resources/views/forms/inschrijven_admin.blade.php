@extends('layouts.beheer')

@section('title')
{{$applicationForm->name}}
@endsection

@section('content')
    <div id="app">
        <form method="POST" action="{{ url('forms/admin/' . $agendaItem->id) }}">
            @csrf
            {{ csrf_field() }}
            <div class="card">
                <div class="card-header">
                    <h3>{{$applicationForm->name}}</h3>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label for="user">Member who will be registered:</label>
                        <select name="user" id="user" class="form-control" required>
                            @foreach ($users as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) old('user'))>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <registration-form rows="{{ json_encode($rows) }}"></registration-form>
                </div>
            </div>

            <div class="my-4">
                <button type="submit" class="btn btn-primary">Submit</button>
                <a class="btn btn-danger btn-close" href="{{url('/forms/users/'. $agendaItem->id)}}">{{'Cancel'}}</a>
            </div>
        </form>
    </div>
@endsection
