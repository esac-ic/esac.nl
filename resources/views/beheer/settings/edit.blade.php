@extends('layouts.beheer')

@section('title')
    {{ 'Edit settings' }}
@endsection

@section('content')
    <div class="card">
        <div class="card-header">
            <h3>{{'Edit settings'}}</h3>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ url('/beheer/settings') }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
            @foreach($settings as $setting)
                <div class="form-group">
                    <label for="{{ 'setting['. $setting->name . ']' }}">{{ trans('settings.' . $setting->name) }}</label>
                    <input type="text" class="form-control" name="{{ 'setting['. $setting->name . ']' }}" id="{{ 'setting['. $setting->name . ']' }}" value="{{ old('setting['. $setting->name . ']', $setting->value) }}">
                </div>
            @endforeach
        </div>
    </div>

    <div class="my-4">
        <button type="submit" class="btn btn-primary">Save</button>
        <a class="btn btn-danger btn-close" href="{{url('/beheer/settings')}}">{{'Cancel'}}</a>
        </form>
    </div>
@endsection
