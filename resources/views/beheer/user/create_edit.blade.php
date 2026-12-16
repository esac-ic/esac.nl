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

    <h1>{{$fields['title']}}</h1>

    <form method="POST" action="{{ url($fields['url']) }}">
        @csrf
        @method($fields['method'])
    <div class="card mt-4" id="personal-info">
        <div class="card-header">
            <h3>{{'Personal'}}</h3>
        </div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-5">
                    <label for="firstname">First name</label>
                    @if(\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
                        <input type="text" class="form-control" name="firstname" id="firstname" value="{{ old('firstname', ($user != null) ? $user->firstname : "") }}" required>
                    @else
                        <input type="text" class="form-control" name="firstname" id="firstname" value="{{ old('firstname', ($user != null) ? $user->firstname : "") }}" required disabled>
                    @endif
                </div>
                <div class="form-group col-md-2">
                    <label for="preposition">Preposition</label>
                    @if(\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
                        <input type="text" class="form-control" name="preposition" id="preposition" value="{{ old('preposition', ($user != null) ? $user->preposition : "") }}">
                    @else
                        <input type="text" class="form-control" name="preposition" id="preposition" value="{{ old('preposition', ($user != null) ? $user->preposition : "") }}" disabled>
                    @endif
                </div>
                <div class="form-group col-md-5">
                    <label for="lastname">Last name</label>
                    @if(\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
                        <input type="text" class="form-control" name="lastname" id="lastname" value="{{ old('lastname', ($user != null) ? $user->lastname : "") }}" required>
                    @else
                        <input type="text" class="form-control" name="lastname" id="lastname" value="{{ old('lastname', ($user != null) ? $user->lastname : "") }}" required disabled>
                    @endif
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="email">Email address</label>
                    <input type="text" class="form-control" name="email" id="email" value="{{ old('email', ($user != null) ? $user->email : "") }}" required>
                </div>
                <div class="form-group col-md-6">
                    <label for="password">Password</label>
                    <input type="password" class="form-control" name="password" id="password" @if ($fields['method'] === "POST") required minlength="8" @endif>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="street">Street</label>
                    <input type="text" class="form-control" name="street" id="street" value="{{ old('street', ($user != null) ? $user->street : "") }}" required>
                </div>
                <div class="form-group col-md-6">
                    <label for="houseNumber">House number</label>
                    <input type="text" class="form-control" name="houseNumber" id="houseNumber" value="{{ old('houseNumber', ($user != null) ? $user->houseNumber : "") }}" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-4">
                    <label for="zipcode">Postal code</label>
                    <input type="text" class="form-control" name="zipcode" id="zipcode" value="{{ old('zipcode', ($user != null) ? $user->zipcode : "") }}" required>
                </div>
                <div class="form-group col-md-4">
                    <label for="city">City</label>
                    <input type="text" class="form-control" name="city" id="city" value="{{ old('city', ($user != null) ? $user->city : "") }}" required>
                </div>
                <div class="form-group col-md-4">
                    <label for="country">Country</label>
                    <select name="country" id="country" class="form-control" required>
                        @foreach (trans("countries") as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) old('country', ($user != null) ? $user->country : "NL"))>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="phonenumber">Phone number</label>
                    <input type="text" class="form-control" name="phonenumber" id="phonenumber" value="{{ old('phonenumber', ($user != null) ? $user->phonenumber : "") }}" required>
                </div>
                <div class="form-group col-md-6">
                    <label for="phonenumber_alt">Alternative phone number</label>
                    <input type="text" class="form-control" name="phonenumber_alt" id="phonenumber_alt" value="{{ old('phonenumber_alt', ($user != null) ? $user->phonenumber_alt : "") }}">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="birthDay">Birthdate</label>
                    <div class="input-group date" id="birthDayBox" data-target-input="nearest">
                        <input type='text' class="form-control datetimepicker-input" id="birthDay" name="birthDay" data-target="#birthDayBox" value="{{($user != null) ? \Carbon\Carbon::parse($user->birthDay)->format('d-m-Y') : \Carbon\Carbon::now()->format('d-m-Y')}}" required="required">
                        <div class="input-group-append" data-target="#birthDayBox" data-toggle="datetimepicker">
                            <div class="input-group-text"><i class="ion-calendar"></i></div>
                        </div>
                    </div>
                </div>
                <div class="form-group col-md-6">
                    <label for="kind_of_member">Type of member</label>
                    @if(\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
                        <select name="kind_of_member" id="kind_of_member" class="form-control" required>
                            @foreach (trans('kind_of_member') as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) old('kind_of_member', ($user != null) ? $user->kind_of_member : ""))>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    @else
                        <select name="kind_of_member" id="kind_of_member" class="form-control" required disabled>
                            @foreach (trans('kind_of_member') as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) old('kind_of_member', ($user != null) ? $user->kind_of_member : ""))>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
            </div>
            <div class="form-group">
                <label for="remark">Remarks</label>
                @if(\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
                    <input type="text" class="form-control" name="remark" id="remark" value="{{ old('remark', ($user != null) ? $user->remark : "") }}">
                @else
                    <input type="text" class="form-control" name="remark" id="remark" value="{{ old('remark', ($user != null) ? $user->remark : "") }}" disabled>
                @endif
            </div>
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header">
            <h3>{{'Financial'}}</h3>
        </div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-4">
                    <label for="BIC">BIC</label>
                    <input type="text" class="form-control" name="BIC" id="BIC" value="{{ old('BIC', ($user != null) ? $user->BIC : "") }}">
                </div>
                <div class="form-group col-md-8">
                    <label for="IBAN">IBAN</label>
                    <input type="text" class="form-control" name="IBAN" id="IBAN" value="{{ old('IBAN', ($user != null) ? $user->IBAN : "") }}" required>
                </div>
            </div>
            <div class="form-check">
                <input type="checkbox" class="form-check-input" name="incasso" id="incasso" value="1" @checked(old('incasso', ! session()->hasOldInput() && $user != null && $user->incasso === 1))>
                <label for="incasso" class="form-check-label">Accept Automatic Collection</label>
            </div>
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header">
            <h3>{{'Emergency contact'}}</h3>
        </div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-8">
                    <label for="emergencyname">Contact name</label>
                    <input type="text" class="form-control" name="emergencyname" id="emergencyname" value="{{ old('emergencyname', ($user != null) ? $user->emergencyname : "") }}">
                </div>
                <div class="form-group col-md-4">
                    <label for="emergencyrelation">Relationship</label>
                    <input type="text" class="form-control" name="emergencyrelation" id="emergencyrelation" value="{{ old('emergencyrelation', ($user != null) ? $user->emergencyrelation : "") }}" placeholder="e.g. father, mother, partner, friend">
                </div>
            </div>
            <div class="form-group">
                <label for="emergencyNumber">Emergency phone number</label>
                <input type="text" class="form-control" name="emergencyNumber" id="emergencyNumber" value="{{ old('emergencyNumber', ($user != null) ? $user->emergencyNumber : "") }}" required>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="emergencystreet">Emergency address street</label>
                    <input type="text" class="form-control" name="emergencystreet" id="emergencystreet" value="{{ old('emergencystreet', ($user != null) ? $user->emergencystreet : "") }}" required>
                </div>
                <div class="form-group col-md-6">
                    <label for="emergencyHouseNumber">Emergency address house number</label>
                    <input type="text" class="form-control" name="emergencyHouseNumber" id="emergencyHouseNumber" value="{{ old('emergencyHouseNumber', ($user != null) ? $user->emergencyHouseNumber : "") }}" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-4">
                    <label for="emergencyzipcode">Emergency postal code</label>
                    <input type="text" class="form-control" name="emergencyzipcode" id="emergencyzipcode" value="{{ old('emergencyzipcode', ($user != null) ? $user->emergencyzipcode : "") }}" required>
                </div>
                <div class="form-group col-md-4">
                    <label for="emergencycity">Emergency city</label>
                    <input type="text" class="form-control" name="emergencycity" id="emergencycity" value="{{ old('emergencycity', ($user != null) ? $user->emergencycity : "") }}" required>
                </div>
                <div class="form-group col-md-4">
                    <label for="emergencycountry">Emergency country</label>
                    <select name="emergencycountry" id="emergencycountry" class="form-control" required>
                        @foreach (trans("countries") as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) old('emergencycountry', ($user != null) ? $user->emergencycountry : "NL"))>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>
    @if(\Illuminate\Support\Facades\Auth::user()->hasRole(Config::get('constants.Administrator')))
        <div class="card mt-4">
            <div class="card-header">
                <h3>{{ 'Roles' }}</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                        @foreach($roles as $role)
                            <div class="form-check">
                                @if($ownedRoles->contains($role->id))
                                    <input class="form-check-input" type="checkbox" name="roles[]" value="{{$role->id}}" id="{{$role->id}}" checked>
                                @else
                                    <input class="form-check-input" type="checkbox" name="roles[]" value="{{$role->id}}" id="{{$role->id}}">
                                @endif
                                <label class="form-check-label" for="{{$role->id}}">{{$role->name}}</label>
                            </div>
                        @endforeach
                </div>
            </div>
        </div>
    @endif
    <div class="my-4">
        <button type="submit" class="btn btn-primary">Save</button>
        <a class="btn btn-danger" href="{{ ($user == null) ? ('/users') : ('/users/' . $user->id)}}">{{'Cancel'}}</a>
    </div>

    </form>
@endsection

@push('scripts')
    @vite(['resources/assets/js/vendor/moment.js', 'resources/assets/js/vendor/tempusdominus.js'])
    <script type="module">
        $('#birthDayBox').datetimepicker({
            locale: 'nl',
            format: 'L',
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
        });
        $(function(){
            $('#birthDayBox').datetimepicker();
        })
        $(function () {
            $('#datetimepicker1').datetimepicker();
        });
    </script>
@endpush
