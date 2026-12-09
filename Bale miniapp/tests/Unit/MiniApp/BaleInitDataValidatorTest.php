<?php

namespace Tests\Unit\MiniApp;

use App\Services\MiniApp\TelegramInitDataValidator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BaleInitDataValidatorTest extends TestCase
{
    private const BOT_TOKEN = '123456:TEST-BALE-TOKEN';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('miniapp.bot_token', self::BOT_TOKEN);
        config()->set('app.debug', false);
    }

    #[Test]
    public function it_accepts_a_bale_signed_init_data_query_string(): void
    {
        $initData = $this->sign([
            'auth_date' => (string) time(),
            'query_id' => 'AAE',
            'user' => json_encode([
                'id' => 42,
                'first_name' => 'علی',
                'username' => 'ali',
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $user = app(TelegramInitDataValidator::class)->validate($initData);

        $this->assertSame('42', $user['id']);
        $this->assertSame('علی', $user['first_name']);
        $this->assertSame('ali', $user['username']);
    }

    #[Test]
    public function it_rejects_a_tampered_hash(): void
    {
        $initData = $this->sign([
            'auth_date' => (string) time(),
            'user' => json_encode(['id' => 1, 'first_name' => 'A']),
        ]);
        $initData = preg_replace('/hash=[0-9a-f]+/', 'hash='.str_repeat('ab', 32), $initData) ?? $initData;

        $this->expectExceptionMessage('initData signature is invalid.');
        app(TelegramInitDataValidator::class)->validate($initData);
    }

    #[Test]
    public function it_prefers_json_body_over_headers(): void
    {
        $initData = $this->sign([
            'auth_date' => (string) time(),
            'user' => json_encode(['id' => 99, 'first_name' => 'Body']),
        ]);

        $request = \Illuminate\Http\Request::create('/api/auth/bale', 'POST', [
            'init_data' => $initData,
        ], [], [], [
            'HTTP_X_BALE_INIT_DATA' => 'hash=deadbeef&user=%7B%22id%22%3A1%7D',
        ]);

        $user = app(TelegramInitDataValidator::class)->resolveFromRequest($request);

        $this->assertSame('99', $user['id']);
        $this->assertSame('Body', $user['first_name']);
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function sign(array $fields): string
    {
        ksort($fields, SORT_STRING);
        $checkString = implode("\n", array_map(
            static fn (string $key, string $value): string => $key.'='.$value,
            array_keys($fields),
            array_values($fields),
        ));
        $secret = hash_hmac('sha256', self::BOT_TOKEN, 'WebAppData', true);
        $fields['hash'] = hash_hmac('sha256', $checkString, $secret);

        return http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }
}
