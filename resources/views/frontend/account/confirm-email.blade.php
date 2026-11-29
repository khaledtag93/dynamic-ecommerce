<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('Confirm email change') }}</title>
    <style>
        body { font: 1rem/1.6 system-ui, sans-serif; margin: 0; padding: 1rem; color: #18202b; background: #f4f6f8; }
        main { max-width: 34rem; margin: 3rem auto; background: white; padding: 1.5rem; border-radius: .75rem; }
        input, button { font: inherit; padding: .6rem; box-sizing: border-box; }
        input { display: block; width: 100%; margin: .4rem 0 1rem; }
        button { cursor: pointer; }
        .address { overflow-wrap: anywhere; }
        .error { color: #9b1c1c; }
    </style>
</head>
<body>
<main>
    <h1>{{ __('Confirm email change') }}</h1>
    <p>{{ __('Your current email remains active until you confirm this change.') }}</p>
    <p class="address"><strong>{{ __('New email address') }}:</strong> <bdi>{{ $pendingEmail }}</bdi></p>
    @if ($errors->any())
        <div class="error" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ $confirmationUrl }}">
        @csrf
        <label for="confirmationPassword">{{ __('Current password') }}</label>
        <input id="confirmationPassword" name="current_password" type="password" autocomplete="current-password" required>
        <button type="submit">{{ __('Confirm email change') }}</button>
    </form>
    <p><a href="{{ route('account.index') }}">{{ __('My account') }}</a></p>
</main>
</body>
</html>
