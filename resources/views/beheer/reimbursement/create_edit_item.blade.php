@extends('layouts.beheer')

@section('title')
{{"Edit Item"}}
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
    {!! Form::hidden('reimbursement_id', $reimbursement->id) !!}
    <div class="card mt-4">
    <div class="card-header">
        <h3>{{"General information"}}</h3>
    </div>
    <div class="card-body">
        <div class="form-group">
            {!! Form::label('item', 'Item name') !!}
            {!! Form::text('item', ($reimbursementItem != null) ? $reimbursementItem->item : "", ['class' => 'form-control','required' => 'required']) !!}
        </div>
        <div class="form-group">
            {!! Form::label('amount', 'Cost') !!}
            {!! Form::text('amount', ($reimbursementItem != null) ? $reimbursementItem->amount : "", ['class' => 'form-control','required' => 'required', 'maxlength' => 100 ]) !!}
        </div>
        <div class="form-group">
            {!! Form::label('paidBy', 'Item paid by') !!}
            {!! Form::select('paidBy', $users, ($reimbursementItem != null) ? $reimbursementItem->paidBy : "", ['class' => 'form-control','required' => 'required']) !!}
        </div>
        <div class="form-group">
            {!! Form::label('esacpas', 'Paid using ESAC card') !!}
            {!! Form::hidden('esacpas',0) !!}
            {!! Form::checkbox('esacpas', 1, ($reimbursementItem != null) ? $reimbursementItem->esacpas : 0, ['class' => 'form-control']) !!}
        </div>
    </div>
</div>

    <div class="my-4">
        {!! Form::submit('Save', ['class'=> 'btn btn-primary'] ) !!}
        {!! Form::close() !!}
        <a class="btn btn-danger btn-close" href="{{ ($reimbursementItem == null) ? ('/reimbursement') : ('/reimbursement/' . $reimbursementItem->reimbursement_id)}}">{{'Cancel'}}</a>
    </div>
@endsection