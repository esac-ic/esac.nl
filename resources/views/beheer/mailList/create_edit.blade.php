@extends('layouts.beheer')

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
            <input type="hidden" name="id" value="{{($mailList != null) ? $mailList->getAddress() : ""}}">
            <div class="form-group">
                <label for="address">Email</label>
                <div class="input-group">
                    <input type="text" class="form-control" name="address" id="address" value="{{ old('address', ($mailList != null) ? explode('@',$mailList->getAddress())[0] : "") }}" required aria-describedby="basic-addon3">
                    <div class="input-group-append">
                        <span class="input-group-text" id="basic-addon3">{{ config('services.mailman.domain') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="my-4">
        <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <a class="btn btn-danger btn-close" href="{{ ($mailList == null) ? ('/mailList') : ('/mailList/' . $mailList->address)}}">{{'Cancel'}}</a>
    </div>
@endsection
