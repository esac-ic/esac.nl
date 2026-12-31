@extends('layouts.beheer')

@section('title')
{{$fields['title_content']}}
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

    <form method="POST" action="{{ url($fields['url']) }}" enctype="multipart/form-data">
        @csrf
        @method($fields['method'])
    @include('beheer.agendaItem.create_edit_default_info')
    @include('beheer.agendaItem.create_edit_image')
    @include('beheer.agendaItem.create_edit_content')

    <div class="my-4">
        <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <a class="btn btn-danger btn-close" href="{{ ($agendaItem == null) ? ('/agendaItems') : ('/agendaItems/' . $agendaItem->id)}}">{{'Cancel'}}</a>
    </div>
@endsection

@push('scripts')
@vite(['resources/assets/js/vendor/moment.js', 'resources/assets/js/vendor/tempusdominus.js'])
<script type="module">
    const pickerOptions = {
        locale: 'nl',
        icons: {
            time: 'ion-clock',
            date: 'ion-calendar',
            up: 'ion-android-arrow-up',
            down: 'ion-android-arrow-down',
            previous: 'ion-chevron-left',
            next: 'ion-chevron-right',
            today: 'ion-calendar',
            clear: 'ion-trash-a',
            close: 'ion-close'
        }
    };
    $('#startDateBox, #endDateBox, #subscription_endDateBox').datetimepicker(pickerOptions);
    // An empty publish date keeps the event hidden, so the picker can be cleared and doesn't fill in the current time
    $('#published_atBox').datetimepicker({...pickerOptions, useCurrent: false, buttons: {showClear: true}});

    $(function () {
        $('#startDateBox').datetimepicker();
        $('#startDateBox').datetimepicker();
        $('#endDateBox').datetimepicker({
            useCurrent: false
        });
        $("#startDateBox").on("change.datetimepicker", function (e) {
            $('#endDateBox').datetimepicker('minDate', e.date);
        });
        $("#endDateBox").on("change.datetimepicker", function (e) {
            $('#startDateBox').datetimepicker('maxDate', e.date);
        });
    });

    $(document).ready(function() {
        $('#content_en').summernote(summernoteSettings);
    });

    $('#applicationForm').change(function(){
        if($('#applicationForm').val() === "0"){
            $('#subscription_endDate_box').hide();
        } else {
            $('#subscription_endDate_box').show();
        }
    })
    $("#applicationForm").prepend('<option value="0">No application form</option>');
    @if($agendaItem === null || $agendaItem->application_form_id === null)
        $("#applicationForm").val('0');
    @endif
    $("#applicationForm").change();
</script>
@endpush
