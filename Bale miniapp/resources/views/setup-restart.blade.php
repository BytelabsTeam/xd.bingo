<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ریستارت پلتفرم بله</title>
    <style>
        body { font-family: sans-serif; background: #E1F8A6; margin: 0; padding: 32px; color: #111; }
        .card { max-width: 620px; margin: 0 auto; background: #fff; border: 3px solid #111; border-radius: 18px; padding: 28px; }
        h1 { margin: 0 0 8px; font-size: 22px; }
        p { margin: 8px 0; line-height: 1.6; }
        .ok { color: #0a7a32; font-weight: 700; }
        .bad { color: #b42318; font-weight: 700; }
        .warn { color: #9a6700; font-weight: 700; }
        ul { padding: 0 20px 0 0; }
        li { margin: 6px 0; }
        code { font-size: 13px; word-break: break-all; }
        .box { margin-top: 16px; padding: 12px 14px; border-radius: 12px; border: 2px solid #111; background: #fafafa; }
    </style>
</head>
<body>
    <div class="card">
        <h1 class="ok">ریستارت شد</h1>
        <p>کش Laravel پاک شد و تنظیمات دوباره از <code>.env</code> خوانده می‌شود.</p>
        <ul>
            <li>OPcache: <strong>{{ $opcache ? 'ریست شد' : 'روی این PHP فعال نبود' }}</strong></li>
            <li>توکن بات بله در .env:
                @if ($botTokenSet)
                    <span class="ok">ست شده</span> ({{ $botTokenLength }} کاراکتر)
                @else
                    <span class="bad">خالی است</span>
                @endif
            </li>
            <li>Integration secret:
                @if ($integrationSecretSet)
                    <span class="ok">ست شده</span>
                @else
                    <span class="bad">خالی است</span>
                @endif
            </li>
            <li>VITE_BALE_MOCK: <strong>{{ $mock ?: '(خالی)' }}</strong></li>
            <li>APP_ENV: <strong>{{ $appEnv ?: '(خالی)' }}</strong></li>
            <li>Core (مرورگر / کلاینت): <strong>{{ $coreUrl ?: '(خالی)' }}</strong></li>
            <li>Core (S2S در .env): <strong>{{ $s2sCoreUrl ?: '(خالی)' }}</strong>
                @if ($s2sLooksPrivate)
                    <span class="warn">— آدرس داخلی/داکر؛ از cPanel معمولاً unreachable است</span>
                @endif
            </li>
            <li>Core (S2S مؤثر برای PHP): <strong>{{ $effectiveS2sCoreUrl ?: '(خالی)' }}</strong>
                @if ($s2sAutoFallback)
                    <span class="ok">— auto-fallback به URL عمومی</span>
                @endif
            </li>
            <li>Outbound proxy: <strong>{{ $proxyUrl ?: '(خاموش — direct)' }}</strong></li>
            <li>Realtime (موثر): <strong>{{ $realtimeScheme ?: '?' }}://{{ $realtimeHost ?: '?' }}:{{ $realtimePort ?: '?' }}</strong>
                @if ($realtimePortLooksWrong)
                    <span class="warn">— در .env پورت 8080 بود؛ برای پروداکشن به 443 اصلاح شد</span>
                @endif
            </li>
            <li>Auth endpoint: <strong>{{ $realtimeAuth ?: '(خالی)' }}</strong></li>
            <li>Probe روی S2S تنظیم‌شده در .env:
                @if ($configuredReachable)
                    <span class="ok">OK</span> — {{ $configuredProbeDetail }}
                @else
                    <span class="bad">FAIL</span> — {{ $configuredProbeDetail }}
                @endif
            </li>
            <li>Probe روی S2S مؤثر (همان مسیر mint توکن):
                @if ($coreReachable)
                    <span class="ok">OK</span> — {{ $coreProbeDetail }}
                @else
                    <span class="bad">FAIL</span> — {{ $coreProbeDetail }}
                @endif
            </li>
            <li>باندل Vite هنوز localhost دارد:
                @if ($bakedCoreLooksLocal)
                    <span class="warn">بله</span> (اگر runtime inject درست باشد مشکلی نیست)
                @else
                    <span class="ok">خیر / پیدا نشد</span>
                @endif
            </li>
        </ul>

        @if (! $coreReachable)
            <div class="box">
                <p class="bad">PHP هنوز به Core مؤثر نمی‌رسد.</p>
                <p>
                    <code>test.php</code> / پروکسی تو معمولاً به URL عمومی می‌زند
                    (<code>{{ $coreUrl }}</code>) و برای همین جواب می‌گیرد.
                    بک‌اند مینی‌اپ قبلاً فقط به <code>{{ $s2sCoreUrl }}</code> می‌زد — اگر این IP داکر/لوکال باشد از cPanel تایم‌اوت می‌شود.
                </p>
                <p>در <code>.env</code> این را ست کن و دوباره ریستارت بزن:</p>
                <p>
                    <code>NAHSENAS_CORE_BASE_URL={{ $coreUrl ?: 'https://chat.example.com' }}</code><br>
                    <code>NAHSENAS_CORE_ASSET_URL={{ $coreUrl ?: 'https://chat.example.com' }}</code><br>
                    <code>NAHSENAS_REALTIME_HOST={{ $realtimeHost ?: 'chat.example.com' }}</code><br>
                    <code>NAHSENAS_REALTIME_PORT=443</code><br>
                    <code>NAHSENAS_REALTIME_SCHEME=https</code>
                </p>
                <p>ارور <code>GET method is not supported for route api/broadcasting/auth</code> یعنی وصل شدی — آن روت فقط <strong>POST</strong> است، نه مشکل اتصال.</p>
            </div>
        @elseif ($s2sAutoFallback)
            <div class="box">
                <p class="ok">PHP الان از URL عمومی Core استفاده می‌کند (auto-fallback).</p>
                <p>
                    مقدار <code>NAHSENAS_CORE_BASE_URL={{ $s2sCoreUrl }}</code> از این سرور unreachable است
                    (مثل <code>test.php</code> که به عمومی وصل می‌شود، نه به IP داکر).
                    برای شفافیت بهتر است همان URL عمومی را در .env هم بگذاری:
                </p>
                <p><code>NAHSENAS_CORE_BASE_URL={{ $effectiveS2sCoreUrl }}</code></p>
                <p>مینی‌اپ را ببند و از داخل بله دوباره باز کن.</p>
            </div>
        @else
            <div class="box">
                <p class="ok">PHP به Core وصل می‌شود.</p>
                <p>مینی‌اپ را ببند و دوباره از داخل بله باز کن.</p>
            </div>
        @endif
    </div>
</body>
</html>
