<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SocialPost;
use App\Services\Community\UploadedMediaUrl;

/**
 * Public landing page for a shareable social feed link (…/p/{id}).
 *
 * The mobile app claims the same URL through Android App Links and iOS
 * Universal Links, so a tap opens the post in the app when it is installed and
 * falls back to this preview in the browser otherwise.
 */
class SocialPostWebController extends Controller
{
    public function show(int $post)
    {
        $socialPost = SocialPost::with([
            'author:id,name,avatar,department_id',
            'author.department:id,dept_name',
            'media',
        ])->find($post);

        if (!$socialPost) {
            abort(404);
        }

        $urls = app(UploadedMediaUrl::class);
        $items = collect();

        $primaryType = (string) ($socialPost->media_type ?? 'text');
        $primaryUrl = $socialPost->media_url;
        if ($primaryType !== 'text' && $primaryUrl) {
            $items->push($this->item($urls, [
                'media_type' => $primaryType,
                'media_url' => $primaryUrl,
                'playback_url' => $socialPost->playback_url,
                'thumbnail_url' => $socialPost->thumbnail_url ?: $socialPost->adaptive_thumbnail_url,
            ]));
        }

        foreach ($socialPost->media as $media) {
            if (!$media->media_url) {
                continue;
            }
            $items->push($this->item($urls, [
                'media_type' => (string) $media->media_type,
                'media_url' => $media->media_url,
                'playback_url' => $media->playback_url,
                'thumbnail_url' => $media->thumbnail_url ?: $media->adaptive_thumbnail_url,
            ]));
        }

        return view('public.social-post', [
            'post' => $socialPost,
            'items' => $items->values(),
            'canonicalUrl' => url('/p/'.$socialPost->id),
            // Deep link the "Open in App" button uses: works as soon as the app
            // is installed, without waiting for App Links / Universal Link
            // verification of the https URL.
            'customUrl' => 'kneayerng://p/'.$socialPost->id,
        ]);
    }

    private function item(UploadedMediaUrl $urls, array $media): array
    {
        return [
            'type' => $media['media_type'],
            'url' => $urls->resolve($media['media_url']),
            'playback' => $urls->resolve($media['playback_url']),
            'thumbnail' => $urls->resolve($media['thumbnail_url']),
        ];
    }
}
