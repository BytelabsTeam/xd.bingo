<?php

namespace App\Services\Core\Transport;

use Phrity\Net\Uri;
use ReflectionProperty;
use WebSocket\Client as WebSocketClient;
use WebSocket\Connection;
use WebSocket\Exception\ConnectionException;

/**
 * textalk/websocket Client that opens the TCP/TLS socket through CoreProxyTunnel
 * when NAHSENAS_CORE_*_PROXY is set. Handshake/framing stay in the parent library.
 */
final class ProxiedWebSocketClient extends WebSocketClient
{
    public function __construct(
        string $uri,
        array $options,
        private readonly string $proxyUrl,
    ) {
        parent::__construct($uri, $options);
    }

    protected function connect(): void
    {
        $socketUriProp = new ReflectionProperty(WebSocketClient::class, 'socket_uri');
        $optionsProp = new ReflectionProperty(WebSocketClient::class, 'options');
        $connectionProp = new ReflectionProperty(WebSocketClient::class, 'connection');

        /** @var \Psr\Http\Message\UriInterface $socketUri */
        $socketUri = $socketUriProp->getValue($this);
        /** @var array<string, mixed> $options */
        $options = $optionsProp->getValue($this);

        $connectionProp->setValue($this, null);

        $isWss = $socketUri->getScheme() === 'wss';
        $port = $socketUri->getPort() ?? ($isWss ? 443 : 80);
        $host = (string) $socketUri->getHost();
        $timeout = (int) ($options['timeout'] ?? 25);

        try {
            $socket = CoreProxyTunnel::connect($this->proxyUrl, $host, $port, $isWss, $timeout);
        } catch (\Throwable $e) {
            throw new ConnectionException(
                "Could not open proxied socket to \"{$host}:{$port}\": ".$e->getMessage(),
                0,
                [],
                $e,
            );
        }

        $connection = new Connection($socket, $options);
        if (isset($options['logger']) && is_object($options['logger']) && method_exists($connection, 'setLogger')) {
            $connection->setLogger($options['logger']);
        }
        $connectionProp->setValue($this, $connection);

        if (! $this->isConnected()) {
            throw new ConnectionException("Invalid proxied stream on \"{$host}:{$port}\".");
        }

        $connection->setTimeout($timeout);

        $httpPath = $socketUri->getPath();
        if ($httpPath === '' || $httpPath[0] !== '/') {
            $httpPath = "/{$httpPath}";
        }

        $httpUri = (new Uri)
            ->withPath($httpPath)
            ->withQuery($socketUri->getQuery());

        $key = self::generateKey();

        $headers = [
            'Host' => $host.':'.$port,
            'User-Agent' => 'websocket-client-php',
            'Connection' => 'Upgrade',
            'Upgrade' => 'websocket',
            'Sec-WebSocket-Key' => $key,
            'Sec-WebSocket-Version' => '13',
        ];

        if ($userinfo = $socketUri->getUserInfo()) {
            $headers['authorization'] = 'Basic '.base64_encode($userinfo);
        }

        if (isset($options['origin'])) {
            $headers['origin'] = $options['origin'];
        }

        if (isset($options['headers']) && is_array($options['headers'])) {
            $headers = array_merge($headers, $options['headers']);
        }

        $header = "GET {$httpUri} HTTP/1.1\r\n".implode(
            "\r\n",
            array_map(
                static fn ($name, $value) => "{$name}: {$value}",
                array_keys($headers),
                $headers,
            ),
        )."\r\n\r\n";

        $connection->write($header);

        $response = '';
        do {
            $buffer = $connection->gets(1024);
            $response .= $buffer;
        } while (substr_count($response, "\r\n\r\n") === 0);

        if (! preg_match('#Sec-WebSocket-Accept:\s(.*)$#mUi', $response, $matches)) {
            throw new ConnectionException(sprintf(
                "Connection to '%s' via proxy failed: Server sent invalid upgrade response:\n%s",
                (string) $socketUri,
                $response,
            ));
        }

        $keyAccept = trim($matches[1]);
        $expected = base64_encode(pack('H*', sha1($key.'258EAFA5-E914-47DA-95CA-C5AB0DC85B11')));

        if ($keyAccept !== $expected) {
            throw new ConnectionException('Server sent bad upgrade response via proxy.');
        }
    }
}
