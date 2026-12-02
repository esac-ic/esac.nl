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
                <label for="title">Title</label>
                <input type="text" class="form-control" name="title" id="title" value="{{ old('title', ($book != null) ? $book->title : "") }}" required>
            </div>
            <div class="form-row">
                <div class="form-group col-md-3">
                    <label for="year">Year</label>
                    <input type="number" class="form-control" name="year" id="year" value="{{ old('year', ($book != null) ? $book->year : "") }}" required>
                </div>
                <div class="form-group col-md-3">
                    <label for="country">Country</label>
                    <input type="text" class="form-control" name="country" id="country" value="{{ old('country', ($book != null) ? $book->country : "") }}" required>
                </div>
                <div class="form-group col-md-3">
                    <label for="type">Type</label>
                    <input type="text" class="form-control" name="type" id="type" value="{{ old('type', ($book != null) ? $book->type : "") }}" required>
                </div>
                <div class="form-group col-md-3">
                    <label for="code">Code</label>
                    <input type="text" class="form-control" name="code" id="code" value="{{ old('code', ($book != null) ? $book->code : "") }}" required>
                </div>
            </div>
        </div>
    </div>

    <div class="my-4">
        <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <a class="btn btn-danger btn-close" href="{{ ($book == null) ? ('/books') : ('/books/' . $book->id)}}">{{'Cancel'}}</a>
    </div>
@endsection
