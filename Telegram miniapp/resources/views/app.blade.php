<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="theme-color" content="#E1F8A6">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    <link rel="preload" href="{{ asset('fonts/vazirmatn-arabic-400-normal.woff') }}" as="font" type="font/woff" crossorigin>
    <link rel="preload" href="{{ asset('lottie/xd-thinking.json') }}" as="fetch" crossorigin>
    <link rel="preload" href="{{ asset('lottie/xd-understand.json') }}" as="fetch" crossorigin>
    @php
        $miniappConfig = [
            'defaultAvatarUrl' => asset('images/default-profile.svg'),
            'defaultMaleAvatarUrl' => asset('images/defualt-boy-profile.png'),
            'defaultFemaleAvatarUrl' => asset('images/defualt-girl-profile.png'),
            'deletedAvatarUrl' => asset('images/deleted-profile.svg'),
            'appDebug' => (bool) config('app.debug'),
            'telegramMock' => (bool) config('miniapp.telegram_mock'),
            'devUserId' => config('miniapp.dev_user_id'),
            'telegramBotUsername' => config('telegram.bot_username') ?: null,
            'telegramMiniAppShortName' => config('telegram.miniapp_short_name') ?: 'miniapp',
        ];
    @endphp
    @if (! config('miniapp.telegram_mock'))
        <script src="{{ asset('js/telegram-web-app.js') }}"></script>
    @endif
    <script>
        window.__MINIAPP_CONFIG__ = @json($miniappConfig);
        window.__XD_LOTTIE__ = {
            thinking: @json(asset('lottie/xd-thinking.json')),
            understand: @json(asset('lottie/xd-understand.json')),
        };
    </script>
    @viteReactRefresh
    @vite(['resources/css/miniapp/app.css', 'resources/js/splash-face.ts', 'resources/js/app.js'])
</head>
<body>
    @include('partials.xd-splash')
    <div id="root"></div>
</body>
</html>
