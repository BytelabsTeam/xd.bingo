<?php

namespace Tests\Unit\Support;

use App\Support\MemberRpcPathPolicy;
use PHPUnit\Framework\TestCase;

class MemberRpcPathPolicyTest extends TestCase
{
    public function test_http_only_paths(): void
    {
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('account/me'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('account/logout'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('chat/media/urls'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('plans/purchase/initiate'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('profile/avatar'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('realtime/config'));
        $this->assertFalse(MemberRpcPathPolicy::isHttpOnly('likes/meta'));
        $this->assertFalse(MemberRpcPathPolicy::isHttpOnly('ai-match/list'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('discovery/list'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('geo/me', 'PUT'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('geo/me', 'DELETE'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('geo/me', 'GET'));
        $this->assertFalse(MemberRpcPathPolicy::isHttpOnly('geo/me'));
        $this->assertFalse(MemberRpcPathPolicy::isInvokable('admin/members'));
        $this->assertFalse(MemberRpcPathPolicy::isInvokable('account/me'));
    }

    public function test_profile_photo_multipart_is_http_only_post_only(): void
    {
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('profile/photos', 'POST'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('ai-onboarding/photos', 'POST'));
        $this->assertFalse(MemberRpcPathPolicy::isHttpOnly('profile/photos', 'GET'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('profile/photos', 'GET'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('profile/photos/reorder', 'PUT'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('profile/photos/12', 'DELETE'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('profile/photos/12/primary', 'POST'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('ai-onboarding/photos/skip', 'POST'));
        $this->assertFalse(MemberRpcPathPolicy::isInvokable('profile/photos', 'POST'));
    }

    public function test_chat_messages_send_is_http_only_post_only(): void
    {
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('chat/messages', 'POST'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('chat/messages'));
        $this->assertFalse(MemberRpcPathPolicy::isHttpOnly('chat/messages', 'GET'));
        $this->assertTrue(MemberRpcPathPolicy::isInvokable('chat/messages', 'GET'));
        $this->assertFalse(MemberRpcPathPolicy::isInvokable('chat/messages', 'POST'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('chat/media'));
        $this->assertTrue(MemberRpcPathPolicy::isHttpOnly('chat/media/urls'));
    }
}
