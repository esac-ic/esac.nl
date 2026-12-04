@extends('layouts.beheer')

@section('title')
{{'Reimbursement Details'}}
@endsection

@section('content')
    @if(Session::has('message'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{Session::get('message')}}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif
    
    @if(Session::has('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{Session::get('error')}}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif

    <div class="row mb-3">
        <div class="col-md-6">
            <h1>Reimbursement</h1>
        </div>

        <div class="col-md-6">
            <div class="btn-group mt-2 float-md-right" role="group" aria-label="Actions">
                @if(($reimbursement->status == \App\Enums\ReimbursementStatus::DRAFT) 
                    or (\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator'))))
                    <a href="{{url('/reimbursement/'.$reimbursement->id . '/edit' )}}" class="btn btn-primary">
                        <em class="ion-edit"></em> {{'Edit'}}
                    </a>
                @endif

                @if(app('request')->input('back') != 'false')
                    <a href="{{url('/reimbursement/')}}" class="btn btn-primary">
                        <em class="ion-android-arrow-back"></em> {{'Back'}}
                    </a>
                @endif
                
                <!-- Only allow users to delete reimbursements if it is a draft or rejected. -->
                @if(($reimbursement->status == \App\Enums\ReimbursementStatus::DRAFT)
                    or ($reimbursement->status == \App\Enums\ReimbursementStatus::REJECTED) 
                    or (\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
                )
                <form method="post"
                      action="{{ route("reimbursement.destroy", $reimbursement) }}"
                      onsubmit="return confirm('Are you sure you want to delete this reimbursement?');"
                >
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger"><em class="ion-trash-a"></em> {{'Remove'}}</button>
                </form>
                @endif
            </div>
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header row mb-3">
        <div class="col-md-6">
            <h3>{{'Reimbursement Information'}}</h3>
        </div> 

        @if(($reimbursement->status == \App\Enums\ReimbursementStatus::DRAFT))          
        <div class="col-md-6">
            <div class="float-md-right">
                <div class="btn-group mt-2 float-md-right" role="group" aria-label="Actions">
                <a href="{{ route("reimbursement.submit", $reimbursement) }}" class="btn btn-primary">
                    <span title="{{'Submit draft'}}" class="ion-android-send" aria-hidden="true"></span>
                    {{'Submit draft'}}
                </a>
                </div>
            </div>
        </div>
        @endif
        
        @if(($reimbursement->status == \App\Enums\ReimbursementStatus::REJECTED))          
        <div class="col-md-6">
            <div class="float-md-right">
                <div class="btn-group mt-2 float-md-right" role="group" aria-label="Actions">
                <a href="{{ route("reimbursement.revise", $reimbursement) }}" class="btn btn-primary">
                    <span title="{{'Revise'}}" class="ion-edit" aria-hidden="true"></span>
                    {{'Revise'}}
                </a>
                </div>
            </div>
        </div>
        @endif

        @if(($reimbursement->status == \App\Enums\ReimbursementStatus::PENDING) and (\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator'))))          
        <div class="col-md-6">
            <div class="float-md-right">
                <div class="btn-group mt-2 float-md-right" role="group" aria-label="Actions">
                <a href="{{ route("reimbursement.accept", $reimbursement) }}" class="btn btn-primary">
                    <span title="{{'Accept'}}" class="ion-checkmark" aria-hidden="true"></span>
                    {{'Accept'}}
                </a>
                <a href="{{ route("reimbursement.reject", $reimbursement) }}" class="btn btn-danger">
                    <span title="{{'Reject'}}" class="ion-close" aria-hidden="true"></span>
                    {{'Reject'}}
                </a>
                </div>
            </div>
        </div>
        @endif

        </div>
        <div class="card-body">
            <table class="table table-striped" style="width:100%">
                <tr>
                    <td>{{'Title'}}</td>
                    <td>{{$reimbursement->title}}</td>
                </tr>
                <tr>
                    <td>{{'Short description'}}</td>
                    <td>{{$reimbursement->text}}</td>
                </tr>
                <tr>
                    <td>{{'Total amount'}}</td>
                    <td>{{"€ " . number_format($reimbursement->getAmount(), 2)}}</td>
                </tr>
                <tr>
                    <td>{{'Current status'}}</td>
                    <td>{{$reimbursement->status}}</td>
                </tr>
                <tr>
                    <td>{{'Reimbursement Type'}}</td>
                    <td>{{$reimbursement->type}}</td>
                </tr>
                <tr>
                    <td>{{'Created By'}}</td>
                    <td>{{App\Models\User::find($reimbursement->createdBy)?->getName()}}</td>
                </tr>
                <tr>
                    <td>{{'Created On'}}</td>
                    <td>{{$reimbursement->createdOn}}</td>
                </tr>
            </table>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header row mb-3">
        <div class="col-md-6">
            <h3>{{'Items Bought'}}</h3>
        </div>            
        <div class="col-md-6">
            <div class="float-md-right">
                <div class="btn-group mt-2 float-md-right" role="group" aria-label="Actions">
                <a href="{{url('reimbursement/'.$reimbursement->id.'/item/create')}}" class="btn btn-primary">
                    <span title="{{'New item'}}" class="ion-plus" aria-hidden="true"></span>
                    {{'New Item'}}
                </a>
                </div>
            </div>
        </div>
        </div>
        <div class="card-body">
           <table id="reimbursement_items" class="table table-striped dt-responsive nowrap" style="width:100%">
                <thead>
                <tr>
                    <th>{{'Item'}}</th>
                    <th>{{'Amount'}}</th>
                    <th>{{'Paid by'}}</th>
                    <th>{{'ESAC card'}}</th>
                    <th>{{'Edit'}}</th>
                </tr>
                </thead>
                <tbody>
                </tbody>
            </table>
        </div>
    </div>

<div class="card mt-4">
    <div class="card-header row mb-3">
        <div class="col-md-6">
            <h3>{{'Receipts'}}</h3>
        </div>
        <div class="col-md-6">
            <div class="float-md-right">
                <form method="POST" action="{{ route("receipt.createReceipt", $reimbursement) }}" enctype="multipart/form-data">
                @csrf
                <input type=file id="image_url" name="image_url[]" accept=".jpg, .jpeg, .png" multiple hidden/>
                <label for="image_url" class="btn btn-primary"><em class="ion-plus"></em> {{'Add receipts'}}</label>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-9 mx-2">
        <div class="row">
        @foreach($reimbursement->getReimbursementReceipts()->get() as $receipt) 
            <div class="col-6 col-lg-3 mb-2">
            <a class="receipt-img"><img src="{{ $receipt->getImageUrl() }}" alt=" " class="img-responsive" /></a>
            
            <!-- Only allow users to delete receipts if it is a draft or rejected. -->
            @if(($reimbursement->status == \App\Enums\ReimbursementStatus::DRAFT)
            or ($reimbursement->status == \App\Enums\ReimbursementStatus::REJECTED) 
            or (\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
            )
            <div class="sponsor-logo">
                <form method="post"
                action="{{ route("receipt.destroyReceipt", $receipt) }}"
                onsubmit="return confirm('Are you sure you want to delete this receipt?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger"><em class="ion-trash-a"></em> {{'Remove'}}</button>
                </form>
            </div>
            </div>
            @endif
        @endforeach
        </div>
    </div>
</div>
@endsection

@push('styles')
    <style>
        .icon {
            margin-left: 5px;
        }
    </style>
@endpush

@push('scripts')
    @vite(['resources/assets/js/vendor/datatables.js', 'resources/assets/js/vendor/moment.js', 'resources/assets/js/vendor/tempusdominus.js'])
    <script type="module">

        let reimbursementItemTable = $('#reimbursement_items').DataTable({
            "order": [[0, "asc"]],
            "ajax": {
                'url' : '{{url('api/reimbursementItems?reimbursement=' . $reimbursement->id)}}',
                "dataSrc": "reimbursementItems"
            },
            columnDefs: [
                {width: '15%', targets: [1,3,4]},
                {width: '20%', targets: 2},
                ],
            "columns": [
                {"data": "item"},
                {"data": "amount"},
                {"data": "paidBy"},
                {"data": function(data) {
                    return (data.esacpas) ? "Yes" : "No";
                }},
                {
                    "data": function (data) {
                        return getReimbursementActions(data);
                    }
                },
            ]
        });

        function getReimbursementActions(data) {
            let actions = "";
            actions += '<a class="mr-1 ml-1" href="{{url('reimbursement')}}/' + data.reimbursement_id + '/item/' + data.id + '/edit"><span title="{{'Edit event'}}" class="ion-edit font-size-120 icon" aria-hidden="true"></span></a>';
            return actions;
        }
    </script>

    <script type="module">
        document.getElementById('image_url').addEventListener('change', function() {
            this.form.submit();
        });
    </script>
@endpush