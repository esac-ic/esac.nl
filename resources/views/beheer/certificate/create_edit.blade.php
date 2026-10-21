@extends('layouts.beheer')

@section('title')
{{$fields['title']}}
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
            <h3>{{$fields['title']}}</h3>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ url($fields['url']) }}">
                @csrf
                @method($fields['method'])
            <div class="form-group">
                <label for="name">Name</label>
                <input type="text" class="form-control" name="name" id="name" value="{{ old('name', ($certificate != null) ? $certificate->name : "") }}" required>
            </div>
            <div class="form-group">
                <label for="abbreviation">Abbreviation</label>
                <input type="text" class="form-control" name="abbreviation" id="abbreviation" value="{{ old('abbreviation', ($certificate != null) ? $certificate->abbreviation : "") }}" required>
            </div>
        </div>
    </div>

    <div class="my-4">
        <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <a class="btn btn-danger btn-close" href="{{ ($certificate == null) ? ('/certificates') : ('/certificates/' . $certificate->id)}}">{{'Cancel'}}</a>
    </div>
@endsection
