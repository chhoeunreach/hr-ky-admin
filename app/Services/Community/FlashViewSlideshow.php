<?php

namespace App\Services\Community;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FlashViewSlideshow
{
    public const MAX_SLIDES = 10;

    public function validate(Request $request, CommunityMedia $media): array
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:10000'],
            'slides' => ['required', 'array', 'max:'.self::MAX_SLIDES],
            'slides.*' => ['array:url,file'],
            'slides.*.url' => ['nullable', 'url:http,https', 'max:4096'],
            'slides.*.file' => ['nullable', 'file', 'max:10240', 'mimetypes:image/jpeg,image/png,image/gif,image/webp'],
        ]);
        $slides = [];
        foreach ($data['slides'] as $index => $slide) {
            if (isset($slide['file'])) {
                $slides[] = $slide['file'];
            } elseif (!empty($slide['url'])) {
                try {
                    $slides[] = $media->normalize('image', $slide['url']);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['slides.'.$index.'.url' => $exception->errors()['media_url']]);
                }
            }
        }
        if (count($slides) < 2) {
            throw ValidationException::withMessages(['slides' => 'Add at least two images to the slideshow.']);
        }

        return $slides;
    }

    public function store(array $slides, array &$uploadedPaths): array
    {
        $rows = [];
        foreach ($slides as $position => $slide) {
            if (!is_string($slide)) {
                $path = $slide->store('community', 'public');
                if (!$path) {
                    throw ValidationException::withMessages(['slides' => 'An image could not be uploaded. Please select the files again.']);
                }
                $uploadedPaths[] = $path;
                $slide = url(Storage::disk('public')->url($path));
            }
            $rows[] = ['position' => $position, 'media_url' => $slide];
        }

        return $rows;
    }
}
