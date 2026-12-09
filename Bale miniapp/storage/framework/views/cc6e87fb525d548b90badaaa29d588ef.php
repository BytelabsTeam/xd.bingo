<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="theme-color" content="#E1F8A6">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo e(config('app.name')); ?></title>
    <link rel="preload" href="<?php echo e(asset('fonts/vazirmatn-arabic-400-normal.woff')); ?>" as="font" type="font/woff" crossorigin>
    <link rel="preload" href="<?php echo e(asset('lottie/xd-thinking.json')); ?>" as="fetch" crossorigin>
    <link rel="preload" href="<?php echo e(asset('lottie/xd-understand.json')); ?>" as="fetch" crossorigin>
    <?php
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
    ?>
    <?php if(! config('miniapp.telegram_mock')): ?>
        
        <script src="<?php echo e(asset('js/bale-miniapp.js')); ?>"></script>
        <script>
            if (window.Bale && !window.Telegram) {
                window.Telegram = window.Bale;
            }
        </script>
    <?php endif; ?>
    <script>
        window.__MINIAPP_CONFIG__ = <?php echo json_encode($miniappConfig, 15, 512) ?>;
        window.__XD_LOTTIE__ = {
            thinking: <?php echo json_encode(asset('lottie/xd-thinking.json'), 15, 512) ?>,
            understand: <?php echo json_encode(asset('lottie/xd-understand.json'), 15, 512) ?>,
        };
    </script>
    <?php echo app('Illuminate\Foundation\Vite')->reactRefresh(); ?>
    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/miniapp/app.css', 'resources/js/splash-face.ts', 'resources/js/app.js']); ?>
</head>
<body>
    <?php echo $__env->make('partials.xd-splash', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <div id="root"></div>
</body>
</html>
<?php /**PATH /home/mohamadreza/project/anonBalePlatform/resources/views/app.blade.php ENDPATH**/ ?>