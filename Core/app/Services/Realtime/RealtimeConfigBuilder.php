<?php

namespace App\Services\Realtime;

use App\Models\User;
use App\Support\RealtimeChannel;

class RealtimeConfigBuilder
{
    public function __construct(
        private readonly RealtimeConfigCache $cache,
    ) {}

    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $cached = $this->cache->getForUser((int) $user->id);
        if ($cached !== null) {
            return $cached;
        }

        $payload = array_merge($this->staticConfig(), [
            'user_channel' => RealtimeChannel::user($user->id),
        ]);

        $this->cache->putForUser((int) $user->id, $payload);

        return $payload;
    }

    /** @return array<string, mixed> */
    private function staticConfig(): array
    {
        $cached = $this->cache->getStatic();
        if ($cached !== null) {
            return $cached;
        }

        $payload = [
            'broadcaster' => 'reverb',
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => (string) config('broadcasting.connections.reverb.client.host'),
            'port' => (int) config('broadcasting.connections.reverb.client.port'),
            'scheme' => (string) config('broadcasting.connections.reverb.client.scheme'),
            'auth_endpoint' => url('/api/broadcasting/auth'),
            'session_channel_prefix' => 'private-session.',
            'events' => [
                'MemberNotificationReceived',
                'ChatMessageReceived',
                'ChatMessageSent',
                'ChatMessagePersisted',
                'ChatMessageUpdated',
                'ChatMessageDeleted',
                'ChatMessagesDeletedFetched',
                'ChatMessagesEditedFetched',
                'ChatInboxUpdated',
                'ChatInboxFetched',
                'ChatSessionDeleted',
                'ChatMessagesFetched',
                'ChatFetchFailed',
                'ChatReadReceiptUpdated',
                'ChatReactionUpdated',
                'RandomMatchStatusUpdated',
                'TruthOrDareMatchStatusUpdated',
                'QuizBattleMatchStatusUpdated',
                'AiMatchListUpdated',
                'MemberRpcSucceeded',
                'MemberRpcFailed',
                'MemberBootstrapSliceFetched',
                'UserPresenceUpdated',
                'TypingUpdated',
            ],
            'client_commands' => [
                'client-send-message',
                'client-mark-read',
                'client-set-reaction',
                'client-remove-reaction',
                'client-delete-message',
                'client-edit-message',
                'client-delete-chat',
                'client-open-media-view',
                'client-close-media-view',
                'client-presence-heartbeat',
                'client-typing',
                'client-fetch-inbox',
                'client-fetch-messages',
                'client-fetch-deleted-messages',
                'client-fetch-edited-messages',
                'client-member-rpc',
                'client-bootstrap-profile',
                'client-bootstrap-subscription',
                'client-bootstrap-entitlements',
                'client-bootstrap-remaining_quotas',
                'client-bootstrap-likes',
                'client-bootstrap-profile_views',
                'client-bootstrap-realtime',
            ],
            'contract_version' => (string) config('nahsenas.integration_contract.version', '2.0.0'),
            'realtime_payload_version' => (int) config('nahsenas.integration_contract.realtime_payload_version', 2),
        ];

        $this->cache->putStatic($payload);

        return $payload;
    }
}
