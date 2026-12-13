<div class="row g-3">
    <div class="col-md-6">
        <label for="title" class="form-label">Title</label>
        <input type="text" id="title" name="title" value="{{ old('title', $page->title) }}"
               class="form-control @error('title') is-invalid @enderror" required>
        @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="slug" class="form-label">Slug <span class="text-secondary small">(auto from title if blank)</span></label>
        <input type="text" id="slug" name="slug" value="{{ old('slug', $page->slug) }}"
               class="form-control @error('slug') is-invalid @enderror">
        @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="excerpt" class="form-label">Excerpt</label>
        <input type="text" id="excerpt" name="excerpt" value="{{ old('excerpt', $page->excerpt) }}"
               class="form-control @error('excerpt') is-invalid @enderror">
        @error('excerpt') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="body" class="form-label">Body</label>
        <textarea id="body" name="body" rows="10" class="form-control @error('body') is-invalid @enderror">{{ old('body', $page->body) }}</textarea>
        @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="meta_title" class="form-label">Meta title</label>
        <input type="text" id="meta_title" name="meta_title" value="{{ old('meta_title', $page->meta_title) }}"
               class="form-control @error('meta_title') is-invalid @enderror">
        @error('meta_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="meta_description" class="form-label">Meta description</label>
        <input type="text" id="meta_description" name="meta_description" value="{{ old('meta_description', $page->meta_description) }}"
               class="form-control @error('meta_description') is-invalid @enderror">
        @error('meta_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <div class="form-check">
            <input type="checkbox" class="form-check-input" id="is_published" name="is_published" value="1"
                   @checked(old('is_published', $page->is_published))>
            <label class="form-check-label" for="is_published">Published</label>
        </div>
    </div>
</div>
