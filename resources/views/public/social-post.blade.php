<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ \Illuminate\Support\Str::limit(strip_tags($post->body ?: 'Social post'), 60) }} | KNEAYERNG HRMS</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($post->body ?: 'A post from the KNEAYERNG HRMS social feed'), 160) }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">

    @php($ogImage = $items->first(fn ($item) => !empty($item['thumbnail'])) ?: $items->first(fn ($item) => $item['type'] === 'image' && !empty($item['url'])))
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ \Illuminate\Support\Str::limit(strip_tags($post->body ?: 'Social post'), 60) }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($post->body ?: ''), 160) }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    @if($ogImage && $ogImage['thumbnail'])
        <meta property="og:image" content="{{ $ogImage['thumbnail'] }}">
    @endif
    <meta name="twitter:card" content="{{ $ogImage && $ogImage['thumbnail'] ? 'summary_large_image' : 'summary' }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Kantumruy Pro', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 24px 16px calc(32px + env(safe-area-inset-bottom));
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 15px;
            color: #065f46;
            margin-bottom: 20px;
            letter-spacing: .02em;
        }
        .brand-dot {
            width: 26px; height: 26px; border-radius: 8px;
            background: linear-gradient(135deg, #059669, #065f46);
            display: inline-flex; align-items: center; justify-content: center;
            color: #fff; font-size: 13px; font-weight: 700;
        }
        .card {
            width: 100%;
            max-width: 560px;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .08);
            overflow: hidden;
        }
        .post { padding: 18px 18px 4px; }
        .author { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
        .avatar {
            width: 42px; height: 42px; border-radius: 50%;
            object-fit: cover; background: #e2e8f0;
            display: flex; align-items: center; justify-content: center;
            color: #64748b; font-weight: 600; flex: none;
        }
        .author-name { font-weight: 600; font-size: 15px; }
        .author-meta { font-size: 12.5px; color: #64748b; }
        .body {
            font-size: 15.5px; line-height: 1.6; color: #1e293b;
            white-space: pre-wrap; word-break: break-word;
            margin-bottom: 14px;
        }
        .media { display: grid; gap: 6px; margin: 0 -18px; }
        .media img, .media video {
            width: 100%; display: block; max-height: 460px;
            object-fit: contain; background: #0f172a;
        }
        .media a { display: block; }
        .attachment {
            display: block; padding: 12px 14px; margin: 0 -18px 14px;
            background: #f8fafc; border-top: 1px solid #e2e8f0;
            color: #0369a1; font-size: 14px; word-break: break-all;
            text-decoration: none;
        }
        .cta {
            padding: 16px 18px 20px;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .cta a.open-app {
            display: block; text-align: center; text-decoration: none;
            background: #059669; color: #fff; font-weight: 600;
            font-size: 15.5px; padding: 13px 16px; border-radius: 12px;
        }
        .cta a.open-app:active { background: #047857; }
        .cta p {
            margin-top: 10px; text-align: center;
            font-size: 12.5px; color: #64748b; line-height: 1.5;
        }
        .cta .hint {
            margin-top: 10px; padding: 10px 12px;
            background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px;
            font-size: 13px; color: #92400e; line-height: 1.5;
        }
        .cta .hint[hidden] { display: none; }
        .cta .hint a { color: #b45309; font-weight: 700; }
        .footnote {
            margin-top: 16px; font-size: 12px; color: #94a3b8; text-align: center;
        }
        @media (max-width: 420px) {
            body { padding: 16px 0 calc(24px + env(safe-area-inset-bottom)); }
            .card { border-radius: 0; box-shadow: none; }
            .brand { margin-bottom: 14px; }
        }
    </style>
</head>
<body>
    <div class="brand"><span class="brand-dot">K</span> KNEAYERNG HRMS</div>

    <div class="card">
        <div class="post">
            <div class="author">
                @if($post->author?->avatar_url)
                    <img class="avatar" src="{{ $post->author->avatar_url }}" alt="">
                @else
                    <div class="avatar">{{ mb_substr($post->author?->name ?? '?', 0, 1) }}</div>
                @endif
                <div>
                    <div class="author-name">{{ $post->author?->name ?? 'Former employee' }}</div>
                    <div class="author-meta">
                        @if($post->author?->department?->dept_name)
                            {{ $post->author->department->dept_name }} ·
                        @endif
                        {{ $post->created_at->diffForHumans() }}
                    </div>
                </div>
            </div>

            @if(trim((string) $post->body) !== '')
                <div class="body">{{ $post->body }}</div>
            @endif

            @if($items->isNotEmpty())
                <div class="media">
                    @foreach($items as $item)
                        @if($item['type'] === 'video')
                            <video
                                controls
                                preload="metadata"
                                playsinline
                                @if($item['thumbnail']) poster="{{ $item['thumbnail'] }}" @endif
                                @if($item['url']) src="{{ $item['url'] }}" @endif></video>
                        @elseif($item['type'] === 'image')
                            <img src="{{ $item['url'] }}" alt="" loading="lazy">
                        @elseif($item['url'])
                            <a class="attachment" href="{{ $item['url'] }}" target="_blank" rel="noopener">{{ $item['url'] }}</a>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>

        <div class="cta">
            {{-- Opens the installed app through the kneayerng:// scheme, which
                 needs no server-side link verification. The script keeps this
                 page in place when the app is missing so the hint can show. --}}
            <a class="open-app" id="open-app" href="{{ $customUrl }}">Open in App</a>
            <p id="open-app-hint" class="hint" role="status" hidden>
                Couldn't open the app — is KNEAYERNG HRMS installed on this device?
                <a href="{{ url('/app') }}">Get the app</a>
            </p>
            <p>Install the KNEAYERNG HRMS app to react, comment and watch this post in full quality.</p>
        </div>
    </div>

    <div class="footnote">Shared from the KNEAYERNG HRMS social feed</div>

    <script>
        (function () {
            var button = document.getElementById('open-app');
            var hint = document.getElementById('open-app-hint');
            if (!button || !hint) return;
            var busy = false;

            button.addEventListener('click', function (event) {
                event.preventDefault();
                if (busy) return;
                busy = true;

                var opened = false;
                var watch = function () {
                    if (document.hidden) {
                        opened = true;
                        document.removeEventListener('visibilitychange', watch);
                    }
                };
                document.addEventListener('visibilitychange', watch);

                var target = button.getAttribute('href');
                var isIOS = /iP(hone|ad|od)/.test(navigator.userAgent) ||
                    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

                if (isIOS) {
                    // Safari only follows custom schemes from a user gesture.
                    window.location.href = target;
                } else {
                    // A hidden frame reaches the installed app without leaving
                    // an "unknown scheme" error page behind when it is missing.
                    var frame = document.createElement('iframe');
                    frame.setAttribute('aria-hidden', 'true');
                    frame.style.cssText =
                        'position:absolute;top:0;left:0;width:1px;height:1px;opacity:0;border:0;';
                    frame.src = target;
                    document.body.appendChild(frame);
                    setTimeout(function () {
                        if (frame.parentNode) frame.parentNode.removeChild(frame);
                    }, 2000);
                }

                setTimeout(function () {
                    document.removeEventListener('visibilitychange', watch);
                    if (!opened && !document.hidden) hint.hidden = false;
                    busy = false;
                }, 1500);
            });
        })();
    </script>
</body>
</html>
