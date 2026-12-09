<?php

namespace App\Services\Core\Transport;

use RuntimeException;

/**
 * Open a TCP (optionally TLS) stream to host:port through an HTTP or SOCKS proxy.
 *
 * Used for WebSocket (textalk/websocket has no native proxy support).
 */
final class CoreProxyTunnel
{
    /**
     * @return resource
     */
    public static function connect(string $proxyUrl, string $targetHost, int $targetPort, bool $tls, int $timeout)
    {
        $proxy = self::parse($proxyUrl);
        $scheme = $proxy['scheme'];

        $errno = 0;
        $errstr = '';
        $proxySocket = @stream_socket_client(
            sprintf('tcp://%s:%d', $proxy['host'], $proxy['port']),
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
        );

        if ($proxySocket === false) {
            throw new RuntimeException("Proxy connect failed ({$proxy['host']}:{$proxy['port']}): {$errstr}");
        }

        stream_set_timeout($proxySocket, $timeout);

        try {
            if (in_array($scheme, ['socks5', 'socks5h'], true)) {
                self::socks5Handshake($proxySocket, $proxy, $targetHost, $targetPort, $scheme === 'socks5h');
            } elseif (in_array($scheme, ['http', 'https'], true)) {
                self::httpConnectHandshake($proxySocket, $proxy, $targetHost, $targetPort);
            } else {
                throw new RuntimeException("Unsupported WebSocket proxy scheme: {$scheme}");
            }
        } catch (\Throwable $e) {
            fclose($proxySocket);
            throw $e;
        }

        if ($tls) {
            $crypto = @stream_socket_enable_crypto(
                $proxySocket,
                true,
                STREAM_CRYPTO_METHOD_TLS_CLIENT,
            );

            if ($crypto !== true) {
                fclose($proxySocket);
                throw new RuntimeException("TLS handshake through proxy failed for {$targetHost}:{$targetPort}");
            }
        }

        return $proxySocket;
    }

    /**
     * @return array{scheme: string, host: string, port: int, user: ?string, pass: ?string}
     */
    public static function parse(string $proxyUrl): array
    {
        $parts = parse_url($proxyUrl);
        if (! is_array($parts) || empty($parts['host'])) {
            throw new RuntimeException("Invalid proxy URL: {$proxyUrl}");
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        $port = isset($parts['port'])
            ? (int) $parts['port']
            : match ($scheme) {
                'https' => 443,
                'socks5', 'socks5h' => 1080,
                default => 8080,
            };

        return [
            'scheme' => $scheme,
            'host' => (string) $parts['host'],
            'port' => $port,
            'user' => isset($parts['user']) ? rawurldecode((string) $parts['user']) : null,
            'pass' => isset($parts['pass']) ? rawurldecode((string) $parts['pass']) : null,
        ];
    }

    /**
     * @param  resource  $socket
     * @param  array{scheme: string, host: string, port: int, user: ?string, pass: ?string}  $proxy
     */
    private static function httpConnectHandshake($socket, array $proxy, string $targetHost, int $targetPort): void
    {
        $authority = $targetHost.':'.$targetPort;
        $headers = [
            "CONNECT {$authority} HTTP/1.1",
            "Host: {$authority}",
            'Proxy-Connection: Keep-Alive',
        ];

        if ($proxy['user'] !== null && $proxy['user'] !== '') {
            $token = base64_encode($proxy['user'].':'.($proxy['pass'] ?? ''));
            $headers[] = 'Proxy-Authorization: Basic '.$token;
        }

        $request = implode("\r\n", $headers)."\r\n\r\n";
        self::writeAll($socket, $request);

        $response = '';
        while (! str_contains($response, "\r\n\r\n")) {
            $chunk = fread($socket, 1024);
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('HTTP CONNECT: empty/failed response from proxy');
            }
            $response .= $chunk;
            if (strlen($response) > 8192) {
                throw new RuntimeException('HTTP CONNECT: proxy response too large');
            }
        }

        if (! preg_match('#^HTTP/\d\.\d\s+200\b#i', $response)) {
            $first = strtok($response, "\r\n") ?: $response;
            throw new RuntimeException('HTTP CONNECT rejected: '.$first);
        }
    }

    /**
     * @param  resource  $socket
     * @param  array{scheme: string, host: string, port: int, user: ?string, pass: ?string}  $proxy
     */
    private static function socks5Handshake(
        $socket,
        array $proxy,
        string $targetHost,
        int $targetPort,
        bool $remoteDns,
    ): void {
        $user = $proxy['user'];
        $pass = $proxy['pass'] ?? '';
        $wantAuth = $user !== null && $user !== '';

        // greeting
        if ($wantAuth) {
            self::writeAll($socket, "\x05\x02\x00\x02");
        } else {
            self::writeAll($socket, "\x05\x01\x00");
        }

        $greeting = self::readExact($socket, 2);
        if ($greeting[0] !== "\x05") {
            throw new RuntimeException('SOCKS5: bad version in greeting');
        }

        $method = ord($greeting[1]);
        if ($method === 0xFF) {
            throw new RuntimeException('SOCKS5: no acceptable auth method');
        }

        if ($method === 0x02) {
            if (! $wantAuth) {
                throw new RuntimeException('SOCKS5: proxy requires username/password');
            }
            $u = $user;
            $p = $pass;
            if (strlen($u) > 255 || strlen($p) > 255) {
                throw new RuntimeException('SOCKS5: credentials too long');
            }
            self::writeAll($socket, "\x01".chr(strlen($u)).$u.chr(strlen($p)).$p);
            $auth = self::readExact($socket, 2);
            if (ord($auth[1]) !== 0x00) {
                throw new RuntimeException('SOCKS5: authentication failed');
            }
        } elseif ($method !== 0x00) {
            throw new RuntimeException('SOCKS5: unsupported auth method '.$method);
        }

        // CONNECT
        $request = "\x05\x01\x00";
        if (filter_var($targetHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $request .= "\x01".inet_pton($targetHost);
        } elseif (filter_var($targetHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $request .= "\x04".inet_pton($targetHost);
        } elseif ($remoteDns) {
            if (strlen($targetHost) > 255) {
                throw new RuntimeException('SOCKS5: hostname too long');
            }
            $request .= "\x03".chr(strlen($targetHost)).$targetHost;
        } else {
            $ip = gethostbyname($targetHost);
            if ($ip === $targetHost || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                throw new RuntimeException("SOCKS5: could not resolve {$targetHost}");
            }
            $request .= "\x01".inet_pton($ip);
        }
        $request .= pack('n', $targetPort);
        self::writeAll($socket, $request);

        $head = self::readExact($socket, 4);
        if ($head[0] !== "\x05") {
            throw new RuntimeException('SOCKS5: bad version in connect reply');
        }
        $status = ord($head[1]);
        if ($status !== 0x00) {
            throw new RuntimeException('SOCKS5: CONNECT failed with status '.$status);
        }

        // Discard bind address + port from the reply.
        $atyp = ord($head[3]);
        if ($atyp === 0x01) {
            self::readExact($socket, 4 + 2);
        } elseif ($atyp === 0x04) {
            self::readExact($socket, 16 + 2);
        } elseif ($atyp === 0x03) {
            $len = ord(self::readExact($socket, 1));
            self::readExact($socket, $len + 2);
        } else {
            throw new RuntimeException('SOCKS5: unknown address type '.$atyp);
        }
    }

    /**
     * @param  resource  $socket
     */
    private static function writeAll($socket, string $data): void
    {
        $written = 0;
        $length = strlen($data);
        while ($written < $length) {
            $n = fwrite($socket, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Proxy write failed');
            }
            $written += $n;
        }
    }

    /**
     * @param  resource  $socket
     */
    private static function readExact($socket, int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($socket, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($socket);
                if (! empty($meta['timed_out'])) {
                    throw new RuntimeException('Proxy read timeout');
                }
                throw new RuntimeException('Proxy read failed (connection closed)');
            }
            $data .= $chunk;
        }

        return $data;
    }
}
