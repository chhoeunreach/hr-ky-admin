<fieldset class="border rounded p-3 mb-2" data-flash-slide>
    <legend class="float-none w-auto px-1 fs-6" data-slide-title>Slide</legend>
    <label class="form-label" for="slide-{{ $index }}-url">Image URL (HTTPS)</label>
    <input class="form-control mb-2" type="url" id="slide-{{ $index }}-url" name="slides[{{ $index }}][url]"
           value="{{ is_string($slideUrl) ? $slideUrl : '' }}" maxlength="4096" placeholder="https://example.com/photo.jpg" data-slide-url>
    @error('slides.'.$index.'.url')<div class="invalid-feedback mt-0">{{ $message }}</div>@enderror
    <label class="form-label" for="slide-{{ $index }}-file">Or upload an image</label>
    <input class="form-control mb-2" type="file" id="slide-{{ $index }}-file" name="slides[{{ $index }}][file]"
           accept="image/jpeg,image/png,image/gif,image/webp" data-slide-file>
    @error('slides.'.$index.'.file')<div class="invalid-feedback mt-0">{{ $message }}</div>@enderror
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-slide-action="up">Move up</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-slide-action="down">Move down</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-slide-action="remove">Remove</button>
    </div>
</fieldset>
