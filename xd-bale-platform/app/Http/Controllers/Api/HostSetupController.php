<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Core\Transport\CoreProxy;
use App\Support\NahsenasCoreUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Throwable;

class HostSetupController extends Controller
{
    public function migrate(Request $request): JsonResponse
    {
        $this->authorizeSetup($request);

        $this->runRestart();
        Artisan::call('migrate', ['--force' => true]);

        return response()->json([
            'ok' => true,
            'migrate' => Artisan::output(),
        ]);
    }

    public function restart(): View
    {
        $this->runRestart();

        $botToken = $this->readEnvFileValue('BALE_BOT_TOKEN');
        $browserCoreUrl = NahsenasCoreUrl::browserBaseUrl();
        $configuredS2s = rtrim((string) config('nahsenas.core_base_url'), '/');
        $effectiveS2s = NahsenasCoreUrl::s2sBaseUrl();
        $realtime = NahsenasCoreUrl::browserRealtime();
        $proxyUrl = CoreProxy::url();

        $configuredProbe = $this->probeCore($configuredS2s);
        $effectiveProbe = $effectiveS2s === $configuredS2s
            ? $configuredProbe
            : $this->probeCore($effectiveS2s);

        $bakedCoreLooksLocal = $this->bakedFrontendPointsAtLocalhost();
        $s2sLooksPrivate = NahsenasCoreUrl::isPrivateOrLocalHost($configuredS2s);
        $realtimePortLooksWrong = $this->readEnvFileValue('NAHSENAS_REALTIME_PORT') === '8080'
            && ! NahsenasCoreUrl::isPrivateOrLocalHost('https://'.($realtime['host'] ?: 'x'));

        return view('setup-restart', [
            'opcache' => function_exists('opcache_reset') && opcache_reset(),
            'botTokenSet' => $botToken !== '',
            'botTokenLength' => strlen($botToken),
            'mock' => $this->readEnvFileValue('VITE_BALE_MOCK'),
            'appEnv' => $this->readEnvFileValue('APP_ENV') ?: (string) config('app.env'),
            'coreUrl' => $browserCoreUrl,
            's2sCoreUrl' => $configuredS2s,
            'effectiveS2sCoreUrl' => $effectiveS2s,
            's2sAutoFallback' => $effectiveS2s !== $configuredS2s,
            's2sLooksPrivate' => $s2sLooksPrivate,
            'realtimeHost' => $realtime['host'],
            'realtimePort' => $realtime['port'],
            'realtimeScheme' => $realtime['scheme'],
            'realtimeAuth' => $realtime['auth_endpoint'],
            'realtimePortLooksWrong' => $realtimePortLooksWrong,
            'proxyUrl' => $proxyUrl,
            'configuredReachable' => $configuredProbe['ok'],
            'configuredProbeDetail' => $configuredProbe['detail'],
            'coreReachable' => $effectiveProbe['ok'],
            'coreProbeDetail' => $effectiveProbe['detail'],
            'bakedCoreLooksLocal' => $bakedCoreLooksLocal,
            'integrationSecretSet' => $this->readEnvFileValue('NAHSENAS_BALE_INTEGRATION_SECRET') !== '',
        ]);
    }

    private function runRestart(): void
    {
        $cacheDir = base_path('bootstrap/cache');
        foreach (['config.php', 'routes-v7.php', 'routes.php', 'events.php'] as $file) {
            $path = $cacheDir.DIRECTORY_SEPARATOR.$file;
            if (is_file($path)) {
                @unlink($path);
            }
        }

        foreach (['optimize:clear', 'config:clear', 'cache:clear', 'route:clear', 'view:clear', 'event:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable) {
            }
        }

        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
    }

    /**
     * @return array{ok: bool, detail: string}
     */
    private function probeCore(string $coreUrl): array
    {
        if ($coreUrl === '') {
            return ['ok' => false, 'detail' => 'NAHSENAS_CORE_BASE_URL خالی است'];
        }

        $upUrl = $coreUrl.'/up';

        try {
            $response = CoreProxy::apply(
                Http::timeout(8)->acceptJson()
            )->get($upUrl);

            if ($response->successful()) {
                return ['ok' => true, 'detail' => 'HTTP '.$response->status().' از '.$upUrl];
            }

            return ['ok' => false, 'detail' => 'HTTP '.$response->status().' از '.$upUrl];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    private function bakedFrontendPointsAtLocalhost(): bool
    {
        $assetsDir = public_path('build/assets');
        if (! is_dir($assetsDir)) {
            return false;
        }

        $files = glob($assetsDir.'/endpoints-*.js') ?: [];
        foreach ($files as $file) {
            $contents = @file_get_contents($file);
            if (! is_string($contents)) {
                continue;
            }
            if (str_contains($contents, 'localhost:8093') || str_contains($contents, 'localhost:8080')) {
                return true;
            }
        }

        return false;
    }

    private function authorizeSetup(Request $request): void
    {
        $expected = $this->readEnvFileValue('SETUP_TOKEN');
        if ($expected === '') {
            $expected = (string) config('app.setup_token');
        }

        $provided = (string) $request->query('token', '');

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            abort(404);
        }
    }

    private function readEnvFileValue(string $key): string
    {
        $path = base_path('.env');
        if (! is_file($path)) {
            return '';
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return '';
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (! str_starts_with($line, $key.'=')) {
                continue;
            }

            return trim(substr($line, strlen($key) + 1), " \t\"'");
        }

        return '';
    }
}
