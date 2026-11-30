<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="UTF-8"><title>{{ __('index.dialog_success_title') }}</title></head>
<body>
    <p data-office-time-saved>{{ $message }}</p>
    <a href="{{ route('admin.office-times.index') }}">{{ __('index.back') }}</a>
</body>
</html>
