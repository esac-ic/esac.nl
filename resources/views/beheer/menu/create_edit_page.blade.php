<div class="card mt-4">
    <div class="card-header"><h3>{{$fields['title_page']}}</h3></div>
    <div class="card-body">
        <div class="form-group">
            <label for="content">Content</label>
            <textarea name="content" id="content" class="form-control" cols="50" rows="10">{{ old('content', ($page != null) ? $page->content : "") }}</textarea>
        </div>
    </div>
</div>
