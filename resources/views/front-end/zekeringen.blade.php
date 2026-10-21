{{--
TODO: toevoegen van voting knoppen zodat mensen kunnen plussen en minnen
Werking van deze pagina
Zekeringen kunnen worden toegevoegd via deze pagina als mensen ingelogd zijn.
Als iemand niet ingelogd is ziet diegene de knop ook niet.
TODO: idee, mensen hun eigen zekeringen laten verwijderen?
TODO: voeg toe moet gewoon plusje worden
--}}

@extends('layouts.app')

@section('content')
<div id="app">
    <div class="container intro-container">
        <div class="row d-flex align-items-stretch">
            <div class="col-sm-8 d-flex flex-wrap">
                <div class="card w-100">
                    <div class="card-body">
                        <h2 class="card-title">{{'Er wordt gezekerd dat...'}}</h2>
                        {!! $content !!}
                    </div>
                </div>     
            </div>
            <div class="col-sm-4 d-flex flex-wrap">
                <div class="card w-100">
                    <div class="card-body">
                        <h4 class="card-title">{{'Add zekering'}}</h4>
                        @if (!Auth::guest())
                            <form method="POST" action="{{ url('api/zekeringen') }}">
                                @csrf
                            <div class="form-group">
                                <label for="zekering_content">Inhoud</label>
                                <textarea name="text" id="zekering_content" class="form-control" required maxlength="150" cols="50" rows="3">{{ old('text', '') }}</textarea>
                            </div>
                            <div class="form-group">
                                <button type="submit" class="btn btn-primary">Voeg toe</button>
                            </div>
                            {{ csrf_field() }}
                            </form>
                        @else
                            {{'You need to be logged in to view the zekeringen'}}
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
    <zekeringen></zekeringen>
</div>
@endsection

@push('scripts')
    <script>
        var LOGDIN = "{{Auth::guest() ? "0" : "1"}}";
        var ADMIN = "{{!Auth::guest() && Auth::getUser()->hasRole(\Config::get('constants.Activity_administrator')) ? "1" : "0"}}"
    </script>
@endpush
