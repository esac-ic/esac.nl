<div class="card">
    <div class="card-header">
        <h3>{{$fields['title_info']}}</h3>
    </div>
    <div class="card-body">
        <div class="form-row">
            <div class="form-group col-md-6">
                <label for="startDate">Start date</label>
                <div class="input-group date" id="startDateBox" data-target-input="nearest">
                    <input type='text' class="form-control datetimepicker-input" id="startDate" name="startDate" data-target="#startDateBox" value="{{($agendaItem != null) ? \Carbon\Carbon::parse($agendaItem->startDate)->format('d-m-Y H:i') : \Carbon\Carbon::now()->addHours(1)->format('d-m-Y H:i')}}" required/>
                     <div class="input-group-append" data-target="#startDateBox" data-toggle="datetimepicker">
                         <div class="input-group-text"><i class="ion-calendar"></i></div>
                     </div>
                 </div>
            </div>
            <div class="form-group col-md-6">
                <label for="startDate">End date</label>
                <div class="input-group date" id="endDateBox" data-target-input="nearest">
                    <input type='text' class="form-control datetimepicker-input" id="endDate" name="endDate" data-target="#endDateBox" value="{{($agendaItem != null) ? \Carbon\Carbon::parse($agendaItem->endDate)->format('d-m-Y H:i') : \Carbon\Carbon::now()->addHours(1)->format('d-m-Y H:i')}}" required/>
                     <div class="input-group-append" data-target="#endDateBox" data-toggle="datetimepicker">
                         <div class="input-group-text"><i class="ion-calendar"></i></div>
                     </div>
                 </div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group col-md-6">
                <label for="applicationForm">Application form</label>
                <select name="applicationForm" id="applicationForm" class="form-control" required>
                    @foreach ($applicationForms as $optionValue => $optionLabel)
                        <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) old('applicationForm', ($agendaItem != null) ? $agendaItem->application_form_id : ""))>{{ $optionLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-6" id="subscription_endDate_box">
                <label for="subscription_endDate">Last possible registration date</label>
                <div class="input-group date" id="subscription_endDateBox" data-target-input="nearest">
                    <input type='text' class="form-control datetimepicker-input" id="subscription_endDate" name="subscription_endDate" data-target="#subscription_endDateBox" value="{{($agendaItem != null) ? \Carbon\Carbon::parse($agendaItem->subscription_endDate)->format('d-m-Y H:i') : \Carbon\Carbon::now()->subDays(7)->format('d-m-Y H:i')}}" required/>
                     <div class="input-group-append" data-target="#subscription_endDateBox" data-toggle="datetimepicker">
                         <div class="input-group-text"><i class="ion-calendar"></i></div>
                     </div>
                 </div>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group col-md-6">
                <label for="category">Category</label>
                <select name="category" id="category" class="form-control" required>
                    @foreach ($agendaItemCategories as $optionValue => $optionLabel)
                        <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) old('category', ($agendaItem != null) ? $agendaItem->category : ""))>{{ $optionLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-6">
                <label for="climbing_activity">Show certificates in the event item</label>
                <input type="checkbox" class="form-control" name="climbing_activity" id="climbing_activity" value="1" @checked(old('climbing_activity', ! session()->hasOldInput() && (($agendaItem != null) ? $agendaItem->climbing_activity : true)))>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group col-md-6">
                {!! Form::label('published_at', 'Publish on') !!}
                <div class="input-group date" id="published_atBox" data-target-input="nearest">
                    <input type='text' class="form-control datetimepicker-input" id="published_at" name="published_at" data-target="#published_atBox" placeholder="{{'Hidden'}}" value="{{old('published_at', ($agendaItem != null) ? $agendaItem->publishDate() : \Carbon\Carbon::now('Europe/Amsterdam')->format('d-m-Y H:i'))}}"/>
                    <div class="input-group-append" data-target="#published_atBox" data-toggle="datetimepicker">
                        <div class="input-group-text"><i class="ion-calendar"></i></div>
                    </div>
                </div>
                <small class="form-text text-muted">{{'The event stays hidden until this moment. Clear it to keep the event hidden.'}}</small>
            </div>
        </div>
    </div>
</div>
