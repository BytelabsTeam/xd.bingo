<?php

/**
 * Standalone Core proxy smoke test (no Composer / Laravel).
 *
 * Usage:
 *   php scripts/test-core-proxy.php
 *   php scripts/test-core-proxy.php --url=https://core.example.com/up
 *   php scripts/test-core-proxy.php --socks=socks5h://127.0.0.1:1080
 *   php scripts/test-core-proxy.php --http=http://127.0.0.1:8080
 *   php scripts/test-core-proxy.php --direct
 *
 * Reads NAHSENAS_CORE_* from .env in the project root when flags are omitted.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
loadEnvFile($root.DIRECTORY_SEPARATOR.'.env');

$opts = getopt('', ['url::', 'socks::', 'http::', 'direct', 'timeout::', 'help']);

if (isset($opts['help'])) {
    fwrite(STDOUT, <<<HELP
Test outbound HTTP to Core through SOCKS / HTTP proxy.

  php scripts/test-core-proxy.php
  php scripts/test-core-proxy.php --socks=socks5h://127.0.0.1:1080
  php scripts/test-core-proxy.php --http=http://127.0.0.1:8080 --url=https://core.example.com/up
  php scripts/test-core-proxy.php --direct

HELP);
    exit(0);
}

$url = trim((string) ($opts['url'] ?? env('NAHSENAS_CORE_BASE_URL', 'http://localhost:8093')));
$path = parse_url($url, PHP_URL_PATH);
if ($path === null || $path === '' || $path === '/') {
    // bare origin → Laravel health endpoint
    $url = rtrim($url, '/').'/up';
}

$timeout = max(1, (int) ($opts['timeout'] ?? env('NAHSENAS_HTTP_TIMEOUT', '15')));
$direct = isset($opts['direct']);

$socks = trim((string) ($opts['socks'] ?? env('NAHSENAS_CORE_SOCKS_PROXY', '')));
$http = trim((string) ($opts['http'] ?? env('NAHSENAS_CORE_HTTP_PROXY', '')));

$proxy = null;
$proxyLabel = 'direct (no proxy)';

if (! $direct) {
    if ($socks !== '') {
        $proxy = normalizeProxy($socks, 'socks5h');
        $proxyLabel = 'SOCKS '.$proxy;
    } elseif ($http !== '') {
        $proxy = normalizeProxy($http, 'http');
        $proxyLabel = 'HTTP '.$proxy;
    }
}

fwrite(STDOUT, "Target : {$url}\n");
fwrite(STDOUT, "Proxy  : {$proxyLabel}\n");
fwrite(STDOUT, "Timeout: {$timeout}s\n");
fwrite(STDOUT, str_repeat('-', 48)."\n");

if (! function_exists('curl_init')) {
    fwrite(STDERR, "ERROR: PHP curl extension is required.\n");
    exit(2);
}

$ch = curl_init($url);
if ($ch === false) {
    fwrite(STDERR, "ERROR: curl_init failed.\n");
    exit(2);
}

$headers = [];
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_CONNECTTIMEOUT => $timeout,
    CURLOPT_TIMEOUT => $timeout,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json, text/plain, */*',
        'User-Agent: nahsenas-test-core-proxy/1.0',
    ],
    CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
        $len = strlen($line);
        $trim = trim($line);
        if ($trim !== '' && ! str_starts_with(strtolower($trim), 'http/')) {
            $headers[] = $trim;
        }

        return $len;
    },
]);

if ($proxy !== null) {
    curl_setopt($ch, CURLOPT_PROXY, $proxy);

    $scheme = strtolower((string) (parse_url($proxy, PHP_URL_SCHEME) ?: ''));
    if (in_array($scheme, ['socks5', 'socks5h'], true)) {
        if (defined('CURLPROXY_SOCKS5_HOSTNAME') && ($scheme === 'socks5h' || ! defined('CURLPROXY_SOCKS5'))) {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
        } elseif (defined('CURLPROXY_SOCKS5')) {
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5);
        }
    } elseif ($scheme === 'socks4' && defined('CURLPROXY_SOCKS4')) {
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS4);
    } elseif (defined('CURLPROXY_HTTP')) {
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
    }

    $user = parse_url($proxy, PHP_URL_USER);
    $pass = parse_url($proxy, PHP_URL_PASS);
    if (is_string($user) && $user !== '') {
        curl_setopt($ch, CURLOPT_PROXYUSERPWD, $user.':'.(is_string($pass) ? $pass : ''));
    }
}

$started = microtime(true);
$body = curl_exec($ch);
$elapsedMs = (int) round((microtime(true) - $started) * 1000);
$errno = curl_errno($ch);
$error = curl_error($ch);
$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$primaryIp = (string) curl_getinfo($ch, CURLINFO_PRIMARY_IP);
curl_close($ch);

if ($errno !== 0 || $body === false) {
    fwrite(STDERR, "FAIL   : curl #{$errno} — {$error}\n");
    fwrite(STDERR, "Elapsed: {$elapsedMs}ms\n");
    exit(1);
}

$preview = is_string($body) ? $body : '';
if (strlen($preview) > 400) {
    $preview = substr($preview, 0, 400)."\n…";
}

fwrite(STDOUT, "OK     : HTTP {$status}\n");
fwrite(STDOUT, "Peer IP: ".($primaryIp !== '' ? $primaryIp : '(n/a)')."\n");
fwrite(STDOUT, "Elapsed: {$elapsedMs}ms\n");
if ($headers !== []) {
    fwrite(STDOUT, "Headers:\n  ".implode("\n  ", array_slice($headers, 0, 12))."\n");
}
fwrite(STDOUT, "Body   :\n{$preview}\n");

exit($status > 0 && $status < 500 ? 0 : 1);

// --- helpers -----------------------------------------------------------------

/** @return array<string, string> */
function loadEnvFile(string $path): void
{
    if (! is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        if ($key === '') {
            continue;
        }

        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        $_ENV[$key] = $value;
        putenv("{$key}={$value}");
    }
}

function env(string $key, ?string $default = null): ?string
{
    $value = $_ENV[$key] ?? getenv($key);

    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    return (string) $value;
}

function normalizeProxy(string $value, string $defaultScheme): string
{
    if (! str_contains($value, '://')) {
        return $defaultScheme.'://'.$value;
    }

    return $value;
}
