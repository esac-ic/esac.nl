<div class="card mt-4">
    <div class="card-header">
        <h3>{{$fields['title_content']}}</h3>
    </div>
    <div class="card-body">
        <div class="form-group">
            <label for="title">Title</label>
            <input type="text" class="form-control" name="title" id="title" value="{{ old('title', ($agendaItem != null) ? $agendaItem->title : "") }}" required>
        </div>
        <div class="form-group">
            <label for="shortDescription">Short description (max. 100 characters)</label>
            <input type="text" class="form-control" name="shortDescription" id="shortDescription" value="{{ old('shortDescription', ($agendaItem != null) ? $agendaItem->shortDescription : "") }}" required maxlength="100">
        </div>
        <div class="form-group">
            <label for="content_en">Content</label>
            <textarea name="text" id="content_en" class="form-control" cols="50" rows="10">{{ old('text', ($agendaItem != null) ? $agendaItem->text : "") }}</textarea>
        </div>
    </div>
</div>
