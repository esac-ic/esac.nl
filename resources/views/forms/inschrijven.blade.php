@extends('layouts.app')

@section('content')
<div class="container intro-container" id="app">
    <form method="POST" action="{{ url($route) }}">
        @csrf
    {{ csrf_field() }}
        <div class="card">
            <div class="card-header">
                <h3>{{ $applicationForm->name }}</h3>
            </div>
            <div class="card-body">
                <registration-form rows="{{ json_encode($rows) }}"></registration-form>
            </div>
        </div>

        <div class="my-4">
            <button type="submit" class="btn btn-primary">Submit</button>
            <a class="btn btn-danger btn-close" href="{{url($cancleRoute)}}">{{'Cancel'}}</a>
        </div>
    </form>
</div>
@endsection
