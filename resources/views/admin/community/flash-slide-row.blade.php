<fieldset class="fv-slide" data-flash-slide>
    <legend class="fv-label" data-slide-title>Slide</legend>
    <div class="fv-field-grid">
        <div>
            <label class="form-label" for="slide-{{ $index }}-url">Image URL</label>
            <input class="form-control @error('slides.'.$index.'.url') is-invalid @enderror"
                   type="url" id="slide-{{ $index }}-url" name="slides[{{ $index }}][url]"
                   value="{{ is_string($slideUrl) ? $slideUrl : '' }}" maxlength="4096" placeholder="https://example.com/photo.jpg" data-slide-url>
            @error('slides.'.$index.'.url')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div>
            <label class="form-label" for="slide-{{ $index }}-file">Or upload an image</label>
            <input class="form-control @error('slides.'.$index.'.file') is-invalid @enderror"
                   type="file" id="slide-{{ $index }}-file" name="slides[{{ $index }}][file]"
                   accept="image/jpeg,image/png,image/gif,image/webp" data-slide-file>
            @error('slides.'.$index.'.file')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="d-flex flex-wrap gap-1 mt-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-slide-action="up">Move up</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-slide-action="down">Move down</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-slide-action="remove">Remove</button>
    </div>
</fieldset>
