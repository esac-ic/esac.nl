@extends('layouts.beheer')

@section('title')
{{"Edit Reimbursement"}}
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


    {!! Form::open(['method'=>$method, 'url'=>$url, 'enctype' => 'multipart/form-data'])  !!}
    <div class="card mt-4">
    <div class="card-header">
        <h3>{{"General information"}}</h3>
    </div>
    <div class="card-body">
        <div class="form-group">
            {!! Form::label('title', 'Title') !!}
            {!! Form::text('title', ($reimbursement != null) ? $reimbursement->title : "", ['class' => 'form-control','required' => 'required']) !!}
        </div>
        <div class="form-group">
            {!! Form::label('text', 'Short description (max. 100 characters)') !!}
            {!! Form::text('text', ($reimbursement != null) ? $reimbursement->text : "", ['class' => 'form-control','required' => 'required', 'maxlength' => 100 ]) !!}
        </div>
        <div class="form-group">
            {!! Form::label('type', 'Type') !!}
            {!! Form::select('type', \App\Enums\ReimbursementType::labels(), ($reimbursement != null) ? $reimbursement->type->value : "Activity", ['class' => 'form-control','required' => 'required']) !!}
        </div>
    </div>
</div>


    <div class="my-4">
        {!! Form::submit('Save', ['class'=> 'btn btn-primary'] ) !!}
        {!! Form::close() !!}
        <a class="btn btn-danger btn-close" href="{{ ($reimbursement == null) ? ('/reimbursement') : ('/reimbursement/' . $reimbursement->id)}}">{{'Cancel'}}</a>
    </div>
@endsection