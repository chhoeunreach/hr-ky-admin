<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ __('index.dialog_success_title') ?? 'Success' }}</title>
</head>
<body>
    <p>{{ $message }}</p>
    <a href="javascript:void(0)" data-index-url="{{ route('admin.telegram-schedules.index') }}" onclick="if(window.parent!==window)window.parent.postMessage({type:'telegram-schedule-action-saved',message:@json($message),id:@json($schedule->id ?? null)},window.location.origin);">{{ __('index.close') ?? 'Close' }}</a>
    <script>
        if (window.parent !== window) {
            window.parent.postMessage({
                type: 'telegram-schedule-action-saved',
                message: @json($message),
                id: @json($schedule->id ?? null)
            }, window.location.origin);
        }
    </script>
</body>
</html>
