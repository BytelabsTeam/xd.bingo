<?php

namespace Tests\Unit;

use App\Services\MiniApp\Support\MemberResponseMapper;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MemberResponseMapperTest extends TestCase
{
    #[Test]
    public function it_closes_miniapp_when_user_joins_search_queue(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapJoinQueue([
            'state' => 'searching',
            'queue' => ['id' => 10, 'match_preference' => 'Anyone'],
            'session' => null,
        ], [
            'total_charged' => 5,
        ]);

        $this->assertTrue($result['close_miniapp']);
        $this->assertFalse($result['matched']);
        $this->assertSame('searching', $result['state']);
    }

    #[Test]
    public function it_closes_miniapp_when_user_is_immediately_matched(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapJoinQueue([
            'state' => 'matched',
            'session' => ['id' => 12],
        ]);

        $this->assertTrue($result['close_miniapp']);
        $this->assertTrue($result['matched']);
    }

    #[Test]
    public function it_uses_fallback_user_id_when_profile_payload_omits_id(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapPublicProfile(
            ['display_name' => 'Sara'],
            fallbackUserId: 42,
        );

        $this->assertSame(42, $result['profile']['user_id']);
    }

    #[Test]
    public function it_maps_blocked_users_from_nested_user_payload(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapBlockedUsers([
            [
                'blocked_user' => [
                    'id' => 55,
                    'display_name' => 'Blocked User',
                ],
            ],
        ], ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 1]);

        $this->assertSame(55, $result['users'][0]['user_id']);
        $this->assertSame('Blocked User', $result['users'][0]['display_name']);
    }

    #[Test]
    public function it_maps_discovery_users_from_nested_profile_payload(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapUserList([
            [
                'id' => 42,
                'profile' => [
                    'display_name' => 'Sara',
                    'avatar_path' => 'avatars/sara.jpg',
                    'gender' => 'Female',
                    'bio' => 'سلام',
                    'verification_status' => 'Verified',
                ],
            ],
        ], ['current_page' => 1, 'last_page' => 1, 'per_page' => 10, 'total' => 1], 0);

        $this->assertSame(42, $result['users'][0]['user_id']);
        $this->assertSame('Sara', $result['users'][0]['display_name']);
        $this->assertSame('female', $result['users'][0]['gender']);
        $this->assertSame('سلام', $result['users'][0]['bio']);
        $this->assertTrue($result['users'][0]['is_verified']);
        $this->assertStringContainsString('/storage/avatars/sara.jpg', (string) $result['users'][0]['avatar_url']);
    }

    #[Test]
    public function it_prefers_avatar_path_over_stale_gallery_photos(): void
    {
        config([
            'nahsenas.core_base_url' => 'http://172.17.0.1:8093',
            'nahsenas.core_asset_url' => 'http://localhost:8093',
        ]);

        $mapper = new MemberResponseMapper;

        $result = $mapper->mapPublicProfile([
            'avatar_path' => 'avatars/current.jpg',
            'photos' => [
                [
                    'url' => 'http://172.17.0.1:8093/storage/profile-photos/onboarding.jpg',
                    'is_primary' => true,
                ],
            ],
        ]);

        $this->assertSame(
            'http://localhost:8093/storage/avatars/current.jpg',
            $result['profile']['avatar_url'],
        );
    }

    #[Test]
    public function it_falls_back_to_primary_photo_when_avatar_path_is_absent(): void
    {
        config([
            'nahsenas.core_base_url' => 'http://172.17.0.1:8093',
            'nahsenas.core_asset_url' => 'http://localhost:8093',
        ]);

        $mapper = new MemberResponseMapper;

        $result = $mapper->mapPublicProfile([
            'photos' => [
                [
                    'url' => 'http://172.17.0.1:8093/storage/profile-photos/onboarding.jpg',
                    'is_primary' => true,
                ],
            ],
        ]);

        $this->assertSame(
            'http://localhost:8093/storage/profile-photos/onboarding.jpg',
            $result['profile']['avatar_url'],
        );
    }

    #[Test]
    public function it_builds_public_storage_url_for_relative_avatar_path(): void
    {
        config([
            'nahsenas.core_base_url' => 'http://172.17.0.1:8093',
            'nahsenas.core_asset_url' => 'http://localhost:8093',
        ]);

        $mapper = new MemberResponseMapper;

        $result = $mapper->mapPublicProfile([
            'avatar_path' => 'avatars/sara.jpg',
        ]);

        $this->assertSame(
            'http://localhost:8093/storage/avatars/sara.jpg',
            $result['profile']['avatar_url'],
        );
    }

    #[Test]
    public function it_maps_accept_cost_on_chat_request(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapChatRequest([
            'id' => 5,
            'status' => 'Pending',
            'initiator_id' => 10,
            'recipient_id' => 99,
            'accept_cost' => 7,
            'counterparty' => [
                'id' => 10,
                'display_name' => 'Sender',
            ],
        ], 'incoming', 99);

        $this->assertSame(7, $result['accept_cost']);
        $this->assertTrue($result['is_actionable']);
    }

    #[Test]
    public function it_maps_accept_chat_request_with_session(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapAcceptChatRequest([
            'status' => 'Accepted',
            'chat_session_id' => 42,
        ], 95);

        $this->assertSame('accepted', $result['status']);
        $this->assertSame(42, $result['chat_session_id']);
        $this->assertArrayNotHasKey('coin_balance', $result);
    }

    #[Test]
    public function it_labels_wallet_ledger_spend_generically(): void
    {
        $mapper = new MemberResponseMapper;

        $member = $mapper->mapWalletLedger([
            ['type' => 'Spend', 'spend_reason' => 'ChatRequestAcceptToMember', 'amount' => -5],
        ], ['current_page' => 1, 'last_page' => 1], 10);

        $this->assertSame('برداشت', $member['items'][0]['label']);
        $this->assertArrayNotHasKey('coin_balance', $member);
    }

    #[Test]
    public function it_maps_own_tags_height_and_ai_texts_from_core_profile(): void
    {
        $mapper = new MemberResponseMapper;

        $result = $mapper->mapOwnProfile([
            'id' => 7,
            'display_name' => 'Hassan',
            'gender' => 'Male',
            'height' => 178,
            'self_text' => 'اهل کوهنوردی',
            'desired_text' => 'کسی که اهل طبیعت باشه',
            'own_tags' => [
                ['id' => 1, 'name' => 'کوهنوردی', 'category' => 'hobby'],
                ['id' => 2, 'localized_name' => 'سینما', 'category' => 'hobby'],
                ['id' => 1, 'name' => 'کوهنوردی'], // dedupe
            ],
        ]);

        $this->assertSame(178, $result['height']);
        $this->assertSame('اهل کوهنوردی', $result['self_text']);
        $this->assertSame('کسی که اهل طبیعت باشه', $result['desired_text']);
        $this->assertSame([
            ['id' => 1, 'name' => 'کوهنوردی', 'type' => 'hobby'],
            ['id' => 2, 'name' => 'سینما', 'type' => 'hobby'],
        ], $result['tags']);
    }
}
