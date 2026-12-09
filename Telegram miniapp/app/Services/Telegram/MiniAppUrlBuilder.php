<?php

namespace App\Services\Telegram;

class MiniAppUrlBuilder
{
    public function baseUrl(): string
    {
        $configured = trim((string) config('telegram.miniapp_url'));

        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return rtrim((string) config('app.url'), '/').'/miniapp/stranger-chat';
    }

    public function build(?string $startApp = null): string
    {
        $base = rtrim($this->baseUrl(), '/');

        if ($startApp === null || $startApp === '') {
            return $base;
        }

        return $base.'/'.rawurlencode($startApp);
    }

    public function buildRequest(int $requestId): string
    {
        return $this->build('request-'.$requestId);
    }

    public function buildChat(int $sessionId): string
    {
        return $this->build('chat-'.$sessionId);
    }

    public function buildProfile(int $userId): string
    {
        return $this->build('profile-'.$userId);
    }

    public function buildSupport(int $sessionId): string
    {
        return rtrim($this->baseUrl(), '/').'/miniapp/support/'.$sessionId;
    }

    public function buildSparkles(): string
    {
        return $this->build('sparkles');
    }

    public function buildLikes(): string
    {
        return $this->build('likes');
    }

    /** Contract 6.9.0 — likes inbox with Views sub-tab. */
    public function buildProfileViews(): string
    {
        return $this->build('views');
    }

    public function buildPlans(): string
    {
        return $this->build('plans');
    }
}
