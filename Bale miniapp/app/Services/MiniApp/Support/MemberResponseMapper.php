<?php

namespace App\Services\MiniApp\Support;

use App\Enums\ChatRequestStatus;
use App\Enums\Gender;
use App\Support\JalaliCalendar;

class MemberResponseMapper
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $provinceIndex = null;

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $extras
     * @return array<string, mixed>
     */
    public function mapBootstrap(array $profile, array $extras = []): array
    {
        $mappedProfile = $this->mapOwnProfile($profile);

        return array_merge([
            'profile' => $mappedProfile,
            'profile_complete' => $this->isProfileComplete($profile),
            'has_gender_selected' => $mappedProfile['has_gender_selected'],
            'is_verified' => $this->isVerified($profile) || (bool) ($extras['is_verified'] ?? false),
            'pending_incoming_requests' => (int) ($extras['pending_incoming_requests'] ?? 0),
            'has_active_chat' => (bool) ($extras['has_active_chat'] ?? false),
            'in_queue' => (bool) ($extras['in_queue'] ?? false),
            'active_chat_partner_id' => $extras['active_chat_partner_id'] ?? null,
            'waiting_requests_count' => (int) ($extras['waiting_requests_count'] ?? 0),
            'random_search_incomplete_profile_ack' => (bool) ($extras['random_search_incomplete_profile_ack'] ?? false),
            'max_profile_photos' => (int) config('nahsenas.max_profile_photos', 6),
        ], $extras['additional'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function mapOwnProfile(array $profile): array
    {
        return $this->mapProfile($profile, includePrivateFields: true);
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $extras
     * @return array<string, mixed>
     */
    public function mapProfileSaveResponse(array $profile, array $extras = []): array
    {
        return array_merge([
            'profile' => $this->mapOwnProfile($profile),
            'profile_complete' => $this->isProfileComplete($profile),
        ], $extras);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function mapUserList(array $items, array $pagination, int $coinBalance = 0, ?int $activePartnerId = null): array
    {
        $users = array_map(function (array $item) use ($activePartnerId) {
            $mapped = $this->mapDiscoveryUser($item);
            if ($activePartnerId !== null && (int) ($mapped['user_id'] ?? 0) === $activePartnerId) {
                $mapped['is_active_chat_partner'] = true;
            }

            return $mapped;
        }, $items);

        return [
            'users' => $users,
            'meta' => $this->mapPaginationMeta($pagination),
        ];
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function mapPublicProfile(
        array $profile,
        ?array $chatRequest = null,
        ?array $blockStatus = null,
        ?int $fallbackUserId = null,
        ?array $chatSession = null,
    ): array {
        $mapped = $this->mapProfile($profile, includePrivateFields: false, fallbackUserId: $fallbackUserId);

        if ($chatRequest !== null) {
            $mapped['chat_request'] = $chatRequest;
        }

        if ($blockStatus !== null) {
            $mapped['block_status'] = $blockStatus;
        }

        $mapped['chat_session'] = $chatSession;

        return ['profile' => $mapped];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $viewerProfile
     */
    public function mapChatRequestList(array $items, array $pagination, string $direction, int $viewerUserId): array
    {
        $requests = array_map(
            fn (array $item) => $this->mapChatRequest($item, $direction, $viewerUserId),
            $items,
        );

        return [
            'requests' => $requests,
            'meta' => $this->mapPaginationMeta($pagination),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function mapChatSessionList(array $items, array $pagination): array
    {
        return [
            'sessions' => array_map(fn (array $item) => $this->mapChatSession($item), $items),
            'meta' => $this->mapPaginationMeta($pagination),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function mapChatSession(array $item): array
    {
        $partner = is_array($item['partner'] ?? null) ? $item['partner'] : [];
        $displayName = trim((string) ($partner['display_name'] ?? ''));
        $visibility = strtolower((string) ($partner['visibility'] ?? 'revealed'));
        $partnerUserId = (int) ($partner['id'] ?? $partner['user_id'] ?? 0);

        if ($displayName === '' && $visibility === 'anonymous') {
            $displayName = 'ناشناس';
        } elseif ($displayName === '') {
            $displayName = 'هم‌صحبت';
        }

        $initial = mb_substr($displayName, 0, 1);

        return [
            'session_id' => (int) ($item['session_id'] ?? $item['id'] ?? 0),
            'product_line' => strtolower((string) ($item['product_line'] ?? '')),
            'product_line_label' => $this->chatProductLineLabel((string) ($item['product_line'] ?? '')),
            'last_message_id' => isset($item['last_message_id']) ? (int) $item['last_message_id'] : null,
            'last_message_preview' => (string) ($item['last_message_preview'] ?? ''),
            'last_message_at' => $item['last_message_at'] ?? null,
            'is_active' => (bool) ($item['is_active'] ?? false),
            'is_pinned' => (bool) ($item['is_pinned'] ?? false),
            'unread_count' => (int) ($item['unread_count'] ?? 0),
            'last_message_is_mine' => (bool) ($item['last_message_is_mine'] ?? false),
            'partner' => [
                'user_id' => $partnerUserId > 0 ? $partnerUserId : null,
                'display_name' => $displayName,
                'visibility' => $visibility,
                'initial' => $initial !== '' ? $initial : '؟',
            ],
        ];
    }

    protected function chatProductLineLabel(string $productLine): string
    {
        return match (strtolower($productLine)) {
            'directrequest' => 'درخواست',
            'directchat' => 'پیام مستقیم',
            'randommatch' => 'چت تصادفی',
            'anonymouslink' => 'پیام ناشناس',
            default => 'چت',
        };
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public function mapChatRequestDetail(array $request, int $viewerUserId): array
    {
        $direction = $this->chatRequestDirection($request, $viewerUserId);

        return [
            'chat_request' => $this->mapChatRequest($request, $direction, $viewerUserId),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function mapBlockedUsers(array $items, array $pagination): array
    {
        return [
            'users' => array_map(fn (array $item) => $this->mapBlockedUser($item), $items),
            'meta' => $this->mapPaginationMeta($pagination),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function mapWalletLedger(array $items, array $pagination, int $coinBalance = 0): array
    {
        $currentPage = (int) ($pagination['current_page'] ?? 1);
        $lastPage = (int) ($pagination['last_page'] ?? 1);

        return [
            'items' => array_map(fn (array $item) => $this->mapWalletLedgerItem($item), $items),
            'meta' => [
                'has_more' => $currentPage < $lastPage,
                'next_cursor' => $currentPage < $lastPage ? (string) ($currentPage + 1) : null,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $provinces
     * @return array<string, mixed>
     */
    public function mapProvinces(array $provinces): array
    {
        return [
            'provinces' => array_map(fn (array $province) => $this->mapProvince($province), $provinces),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $cities
     * @return array<string, mixed>
     */
    public function mapCities(array $cities): array
    {
        return [
            'cities' => array_map(fn (array $city) => $this->mapCity($city), $cities),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function mapAcceptChatRequest(array $payload, int $coinBalance = 0): array
    {
        $status = $this->normalizeStatus($payload['status'] ?? null);

        // New model: accepting opens the unified DM thread inside the mini app.
        // Surface the session id so the client can navigate straight into chat.
        return [
            'status' => $status,
            'chat_session_id' => (int) ($payload['chat_session_id'] ?? $payload['session_id'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function mapCancelChatRequest(array $payload, int $coinBalance = 0): array
    {
        return [
            'ok' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $extras
     */
    public function mapJoinQueue(array $payload, array $extras = []): array
    {
        $state = strtolower((string) ($payload['state'] ?? ''));
        $matched = $state === 'matched' || ! empty($payload['session']);
        $inQueue = $matched || $state === 'searching';

        return array_merge([
            'matched' => $matched,
            'close_miniapp' => $inQueue,
            'state' => $state !== '' ? $state : null,
            'total_charged' => (int) ($extras['total_charged'] ?? 0),
        ], $extras);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function mapKycVerify(array $payload): array
    {
        return [
            'is_verified' => (bool) ($payload['is_verified'] ?? true),
            'redirect' => $payload['redirect'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function isProfileComplete(array $profile): bool
    {
        // Contract 11.0.0: trust Core's enrichment badge only. Never invent from
        // legacy height + ≥1 Self tag (that caused false "complete" celebrations).
        if (array_key_exists('profile_completed', $profile)) {
            return (bool) $profile['profile_completed'];
        }

        if (array_key_exists('profile_complete', $profile)) {
            return (bool) $profile['profile_complete'];
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function hasLocation(array $profile): bool
    {
        $province = $profile['province'] ?? null;
        $city = $profile['city'] ?? null;

        if (is_array($province) && $province !== [] && is_array($city) && $city !== []) {
            return true;
        }

        return ! empty($profile['province_id']) && ! empty($profile['city_id']);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function mapProfile(array $profile, bool $includePrivateFields, ?int $fallbackUserId = null): array
    {
        $gender = $this->normalizeGender($profile['gender'] ?? null);

        $resolvedUserId = (int) ($profile['user_id'] ?? $profile['id'] ?? $fallbackUserId ?? 0);

        $height = $profile['height'] ?? null;
        $mappedHeight = is_numeric($height) ? (int) $height : null;
        if ($mappedHeight !== null && ($mappedHeight < 100 || $mappedHeight > 250)) {
            $mappedHeight = null;
        }

        $mapped = [
            'user_id' => $resolvedUserId,
            'display_name' => (string) ($profile['display_name'] ?? ''),
            'gender' => $gender,
            'gender_label' => $this->genderLabel($gender),
            'has_gender_selected' => $gender !== null && $gender !== '',
            'avatar_url' => $this->resolveAvatarUrl($profile),
            'has_custom_avatar' => $this->hasCustomAvatar($profile),
            'age' => $this->resolveAge($profile),
            'height' => $mappedHeight,
            'province' => $this->normalizeProvince($profile['province'] ?? null),
            'city' => $this->normalizeCity($profile['city'] ?? null),
            'mbti' => $profile['mbti'] ?? null,
            'is_verified' => $this->isVerified($profile),
            'is_complete' => $this->isProfileComplete($profile),
            'profile_completed' => $this->isProfileComplete($profile),
            'bio' => $profile['bio'] ?? null,
            'looking_for' => $this->normalizeLookingFor($profile['looking_for'] ?? null),
            'self_text' => array_key_exists('self_text', $profile)
                ? (is_string($profile['self_text']) ? $profile['self_text'] : null)
                : null,
            'desired_text' => array_key_exists('desired_text', $profile)
                ? (is_string($profile['desired_text']) ? $profile['desired_text'] : null)
                : null,
            'tags' => $this->mapProfileTags($profile),
            'photos' => $this->mapProfilePhotos($profile['photos'] ?? []),
            'primary_face_ready' => \App\Support\PrimaryFacePolicy::isReady(
                $profile['primary_face_ready'] ?? null,
                is_array($profile['photos'] ?? null) ? $profile['photos'] : [],
            ),
        ];

        $birth = $this->resolveBirthParts($profile);
        $mapped['birth_year'] = $birth['year'];
        $mapped['birth_month'] = $birth['month'];
        $mapped['birth_day'] = $birth['day'];

        if ($includePrivateFields) {
            $mapped['full_name'] = $profile['full_name'] ?? null;
            $mapped['random_search_incomplete_profile_ack'] = (bool) ($profile['random_search_incomplete_profile_ack'] ?? false);
        }

        if (array_key_exists('has_chat', $profile)) {
            $mapped['has_chat'] = (bool) $profile['has_chat'];
        }

        return $mapped;
    }

    /**
     * @param  array<int, mixed>  $photos
     * @return list<array<string, mixed>>
     */
    public function mapProfilePhotos(array $photos): array
    {
        $mapped = [];

        foreach ($photos as $photo) {
            if (! is_array($photo)) {
                continue;
            }

            $url = $photo['url'] ?? null;
            if (! is_string($url) || $url === '') {
                continue;
            }

            $mapped[] = [
                'id' => (int) ($photo['id'] ?? 0),
                'url' => $this->rewriteAssetUrl($url),
                'sort_order' => (int) ($photo['sort_order'] ?? 0),
                'is_primary' => (bool) ($photo['is_primary'] ?? false),
                'face_detected' => array_key_exists('face_detected', $photo)
                    ? ($photo['face_detected'] === null ? null : (bool) $photo['face_detected'])
                    : null,
                'analysis_pending' => (bool) ($photo['analysis_pending'] ?? false),
            ];
        }

        usort($mapped, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function mapPhotoGalleryResponse(array $response): array
    {
        $fromCore = isset($response['max_photos']) && is_numeric($response['max_photos'])
            ? (int) $response['max_photos']
            : null;

        return [
            'photos' => $this->mapProfilePhotos($response['photos'] ?? []),
            'max_profile_photos' => max(1, $fromCore ?? (int) config('nahsenas.max_profile_photos', 6)),
            'primary_face_ready' => \App\Support\PrimaryFacePolicy::isReady(
                $response['primary_face_ready'] ?? null,
                is_array($response['photos'] ?? null) ? $response['photos'] : [],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function prepareDiscoveryRecord(array $item): array
    {
        return $this->unwrapUserRecord($item);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function mapDiscoveryUser(array $item): array
    {
        $item = $this->unwrapUserRecord($item);
        $mapped = $this->mapProfile($item, includePrivateFields: false);

        if (isset($item['chat_request']) && is_array($item['chat_request'])) {
            $viewerId = (int) ($item['viewer_user_id'] ?? 0);
            $direction = $this->chatRequestDirection($item['chat_request'], $viewerId);
            $mapped['chat_request'] = $this->mapChatRequest($item['chat_request'], $direction, $viewerId);
        }

        if (isset($item['status_label'])) {
            $mapped['status_label'] = (string) $item['status_label'];
        }

        $mapped['is_active_chat_partner'] = (bool) ($item['is_active_chat_partner'] ?? false);

        if (isset($item['chat_session_id']) && (int) $item['chat_session_id'] > 0) {
            $mapped['chat_session_id'] = (int) $item['chat_session_id'];
        }

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public function mapChatRequest(array $request, string $direction, int $viewerUserId): array
    {
        $status = $this->normalizeStatus($request['status'] ?? null);
        $counterparty = $request['counterparty'] ?? $request['partner'] ?? null;

        if (! is_array($counterparty)) {
            $counterparty = $this->buildCounterpartyFromRequest($request, $viewerUserId);
        }

        $mapped = [
            'id' => (int) ($request['id'] ?? 0),
            'status' => $status,
            'status_label' => $this->chatRequestStatusLabel($status, $direction),
            'direction' => $direction,
            'is_actionable' => $this->isChatRequestActionable($status, $direction),
            'can_cancel' => $this->canCancelChatRequest($status, $direction),
            'counterparty' => $this->mapProfile($counterparty, includePrivateFields: false),
        ];

        if (array_key_exists('accept_cost', $request)) {
            $mapped['accept_cost'] = max(0, (int) $request['accept_cost']);
        }

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function mapBlockedUser(array $item): array
    {
        return $this->mapProfile($this->unwrapUserRecord($item), includePrivateFields: false);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function mapWalletLedgerItem(array $item): array
    {
        $amount = (int) ($item['amount'] ?? $item['signed_amount'] ?? 0);

        return [
            'id' => (int) ($item['id'] ?? 0),
            'kind' => $amount >= 0 ? 'credit' : 'debit',
            'signed_amount' => $amount,
            'label' => $this->walletTransactionLabel($item),
            'occurred_at' => $item['created_at'] ?? $item['occurred_at'] ?? null,
        ];
    }

    protected function normalizeProvince(mixed $province): ?array
    {
        if (is_string($province) && $province !== '') {
            return [
                'name_fa' => $province,
                'name_en' => '',
            ];
        }

        return $this->mapProvince($province);
    }

    protected function normalizeCity(mixed $city): ?array
    {
        if (is_string($city) && $city !== '') {
            return [
                'name_fa' => $city,
                'name_en' => '',
            ];
        }

        return $this->mapCity($city);
    }

    /**
     * @param  array<string, mixed>|null  $province
     * @return array<string, mixed>|null
     */
    protected function mapProvince(mixed $province): ?array
    {
        if (! is_array($province) || $province === []) {
            return null;
        }

        return [
            'id' => (int) ($province['id'] ?? 0),
            'name_fa' => (string) ($province['name_fa'] ?? $province['name'] ?? ''),
            'name_en' => (string) ($province['name_en'] ?? $province['slug'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $city
     * @return array<string, mixed>|null
     */
    protected function mapCity(mixed $city): ?array
    {
        if (! is_array($city) || $city === []) {
            return null;
        }

        return [
            'id' => (int) ($city['id'] ?? 0),
            'name_fa' => (string) ($city['name_fa'] ?? $city['name'] ?? ''),
            'name_en' => (string) ($city['name_en'] ?? $city['slug'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $pagination
     * @return array<string, mixed>
     */
    protected function mapPaginationMeta(array $pagination): array
    {
        return [
            'current_page' => (int) ($pagination['current_page'] ?? 1),
            'last_page' => (int) ($pagination['last_page'] ?? 1),
            'per_page' => (int) ($pagination['per_page'] ?? 10),
            'total' => (int) ($pagination['total'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    protected function buildCounterpartyFromRequest(array $request, int $viewerUserId): array
    {
        $initiatorId = (int) ($request['initiator_id'] ?? 0);
        $recipientId = (int) ($request['recipient_id'] ?? 0);
        $targetId = $initiatorId === $viewerUserId ? $recipientId : $initiatorId;

        return [
            'user_id' => $targetId,
            'id' => $targetId,
            'display_name' => $request['counterparty_display_name'] ?? 'کاربر',
        ];
    }

    public function chatRequestDirection(array $request, int $viewerUserId): string
    {
        $role = strtolower((string) ($request['role'] ?? ''));

        if ($role === 'recipient' || $role === 'receiver') {
            return 'incoming';
        }

        if ($role === 'sender' || $role === 'initiator') {
            return 'outgoing';
        }

        $initiatorId = (int) ($request['initiator_id'] ?? 0);

        return $initiatorId === $viewerUserId ? 'outgoing' : 'incoming';
    }

    protected function isChatRequestActionable(string $status, string $direction): bool
    {
        if ($status === 'pending') {
            return true;
        }

        if ($status === 'waiting' && $direction === 'incoming') {
            return true;
        }

        return false;
    }

    protected function canCancelChatRequest(string $status, string $direction): bool
    {
        if ($status === 'waiting') {
            return true;
        }

        return $status === 'pending' && $direction === 'outgoing';
    }

    protected function chatRequestStatusLabel(string $status, string $direction): string
    {
        return match ($status) {
            'pending' => $direction === 'incoming' ? 'درخواست دریافتی' : 'در انتظار پاسخ',
            'waiting' => 'در صف اتصال',
            'accepted' => 'پذیرفته شده',
            'rejected' => 'رد شده',
            'cancelled' => 'لغو شده',
            'expired' => 'منقضی شده',
            default => '—',
        };
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function walletTransactionLabel(array $item): string
    {
        $type = (string) ($item['type'] ?? '');

        return match ($type) {
            'Purchase' => 'خرید',
            'Spend' => 'برداشت',
            'ReferralReward', 'ReferralBonus' => 'پاداش دعوت',
            'SignupBonus' => 'هدیه ثبت‌نام',
            'AdminGrant' => 'شارژ مدیر',
            'AdminDeduct' => 'کسر مدیر',
            'Refund' => 'بازگشت وجه',
            default => (int) ($item['amount'] ?? 0) >= 0 ? 'واریز' : 'برداشت',
        };
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function resolveAvatarUrlFromRecord(array $profile): ?string
    {
        return $this->resolveAvatarUrl($profile);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function resolvePrimaryPhotoUrlFromRecord(array $profile): ?string
    {
        $photoUrl = $this->resolvePrimaryPhotoUrl($profile);
        if (! is_string($photoUrl) || $photoUrl === '') {
            return null;
        }

        if (str_starts_with($photoUrl, 'http://') || str_starts_with($photoUrl, 'https://')) {
            return $this->rewriteAssetUrl($photoUrl);
        }

        return $this->publicCoreAssetUrl($photoUrl);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function resolveAvatarUrl(array $profile): ?string
    {
        foreach (['avatar_url', 'avatar_path', 'avatar_ref'] as $key) {
            $value = $profile[$key] ?? null;
            if (! is_string($value) || $value === '') {
                continue;
            }

            if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
                return $this->rewriteAssetUrl($value);
            }

            return $this->publicCoreAssetUrl($value);
        }

        $photoUrl = $this->resolvePrimaryPhotoUrl($profile);
        if ($photoUrl !== null) {
            return $this->rewriteAssetUrl($photoUrl);
        }

        return null;
    }

    /**
     * Core stores avatars on the public disk; browsers load them under /storage/.
     *
     * @param  array<string, mixed>  $profile
     */
    protected function resolvePrimaryPhotoUrl(array $profile): ?string
    {
        $photos = $profile['photos'] ?? null;
        if (! is_array($photos) || $photos === []) {
            return null;
        }

        foreach ($photos as $photo) {
            if (! is_array($photo)) {
                continue;
            }

            $url = $photo['url'] ?? null;
            if (! is_string($url) || $url === '') {
                continue;
            }

            if ($photo['is_primary'] ?? false) {
                return $url;
            }
        }

        $first = $photos[0] ?? null;
        if (is_array($first)) {
            $url = $first['url'] ?? null;
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        return null;
    }

    protected function publicCoreAssetUrl(string $relativePath): string
    {
        $base = (string) (config('nahsenas.core_asset_url') ?: config('nahsenas.core_base_url'));
        $path = ltrim($relativePath, '/');
        if (! str_starts_with($path, 'storage/')) {
            $path = 'storage/'.$path;
        }

        return rtrim($base, '/').'/'.$path;
    }

    /**
     * Rewrite a Core-internal media URL to the configured public asset origin so
     * browsers can reach it. Mirrors ChatService::rewriteCoreMediaUrls — the
     * path and signed query params are preserved so Core's signature still validates.
     */
    protected function rewriteAssetUrl(string $url): string
    {
        $assetUrl = (string) config('nahsenas.core_asset_url');
        if ($assetUrl === '') {
            return $url;
        }

        $coreUrl = (string) config('nahsenas.core_base_url');
        $coreHost = parse_url($coreUrl, PHP_URL_HOST) ?: '';
        if ($coreHost === '') {
            return $url;
        }

        $parsed = parse_url($url);
        if (($parsed['host'] ?? '') !== $coreHost) {
            return $url;
        }

        $corePort = parse_url($coreUrl, PHP_URL_PORT);
        if ($corePort !== null && ($parsed['port'] ?? null) !== $corePort) {
            return $url;
        }

        $path = $parsed['path'] ?? '';
        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

        return rtrim($assetUrl, '/').$path.$query;
    }

    /**
     * Normalise a profile's self-tags into a flat [{id, name, type}] list. Core
     * may return them as `tags.self`, `self_tags`, or a flat `tags` array.
     *
     * @param  array<string, mixed>  $profile
     * @return array<int, array{id: int, name: string, type: string}>
     */
    protected function mapProfileTags(array $profile): array
    {
        $raw = $profile['tags'] ?? null;
        $lists = [];

        if (is_array($profile['own_tags'] ?? null)) {
            $lists[] = $profile['own_tags'];
        }
        if (is_array($raw) && isset($raw['self']) && is_array($raw['self'])) {
            $lists[] = $raw['self'];
        }
        if (is_array($raw) && isset($raw['desired']) && is_array($raw['desired'])) {
            $lists[] = $raw['desired'];
        }
        if (is_array($profile['self_tags'] ?? null)) {
            $lists[] = $profile['self_tags'];
        }
        if (is_array($raw) && array_is_list($raw)) {
            $lists[] = $raw;
        }

        $mapped = [];
        $seen = [];

        foreach ($lists as $list) {
            foreach ($list as $tag) {
                if (! is_array($tag)) {
                    continue;
                }

                $name = trim((string) ($tag['localized_name'] ?? $tag['name'] ?? $tag['label'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $id = (int) ($tag['id'] ?? 0);
                $dedupeKey = $id > 0 ? "id:{$id}" : "name:{$name}";
                if (isset($seen[$dedupeKey])) {
                    continue;
                }
                $seen[$dedupeKey] = true;

                $mapped[] = [
                    'id' => $id,
                    'name' => $name,
                    'type' => (string) ($tag['type'] ?? $tag['category'] ?? ''),
                ];
            }
        }

        return array_values($mapped);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function hasCustomAvatar(array $profile): bool
    {
        foreach (['avatar_url', 'avatar_path', 'avatar_ref'] as $key) {
            if (! empty($profile[$key])) {
                return true;
            }
        }

        return (bool) ($profile['has_custom_avatar'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function hasBirthDate(array $profile): bool
    {
        $parts = $this->resolveBirthParts($profile);

        return $parts['year'] !== null && $parts['month'] !== null && $parts['day'] !== null;
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array{year: ?int, month: ?int, day: ?int}
     */
    protected function resolveBirthParts(array $profile): array
    {
        if (isset($profile['birth_year'], $profile['birth_month'], $profile['birth_day'])) {
            $year = (int) $profile['birth_year'];
            $month = (int) $profile['birth_month'];
            $day = (int) $profile['birth_day'];

            if ($year >= 1300) {
                return ['year' => $year, 'month' => $month, 'day' => $day];
            }
        }

        $birthDate = $profile['birth_date'] ?? null;
        if (is_string($birthDate) && $birthDate !== '') {
            return JalaliCalendar::jalaliPartsFromGregorianDateString($birthDate);
        }

        return ['year' => null, 'month' => null, 'day' => null];
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function resolveAge(array $profile): ?int
    {
        if (isset($profile['age'])) {
            return (int) $profile['age'];
        }

        $birthDate = $profile['birth_date'] ?? null;
        if (is_string($birthDate) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $birthDate, $matches)) {
            $birth = mktime(0, 0, 0, (int) $matches[2], (int) $matches[3], (int) $matches[1]);
            if ($birth !== false) {
                $today = new \DateTimeImmutable('today');
                $birthDay = (new \DateTimeImmutable('@'.$birth))->setTime(0, 0);

                return max(0, $birthDay->diff($today)->y);
            }
        }

        return null;
    }

    protected function normalizeGender(mixed $gender): ?string
    {
        if ($gender === null || $gender === '') {
            return null;
        }

        $value = strtolower((string) $gender);

        return match ($value) {
            'male', Gender::Male->value => 'male',
            'female', Gender::Female->value => 'female',
            'other', Gender::Other->value => 'other',
            default => $value,
        };
    }

    /**
     * Contract 7.1.0 — relationship intent enum on Profile / PublicProfile.
     */
    protected function normalizeLookingFor(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = (string) $value;

        return match ($normalized) {
            'Marriage', 'LongTerm', 'ShortTerm', 'Casual', 'Friendship', 'Undecided' => $normalized,
            default => null,
        };
    }

    protected function genderLabel(?string $gender): ?string
    {
        return match ($gender) {
            'male' => 'پسر',
            'female' => 'دختر',
            'other' => 'سایر',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function formatTelegramPublicSummary(array $profile, ?int $fallbackUserId = null): string
    {
        $mapped = $this->mapProfile($profile, includePrivateFields: false, fallbackUserId: $fallbackUserId);
        $name = trim((string) ($mapped['display_name'] ?? ''));

        if ($name === '') {
            $name = 'کاربر';
        }

        $details = [];

        if ($mapped['age'] !== null) {
            $details[] = $mapped['age'].' ساله';
        }

        if ($mapped['gender_label'] !== null) {
            $details[] = $mapped['gender_label'];
        }

        if ($details === []) {
            return $name;
        }

        return $name.' — '.implode('، ', $details);
    }

    protected function normalizeStatus(mixed $status): string
    {
        if ($status instanceof ChatRequestStatus) {
            return strtolower($status->value);
        }

        return strtolower((string) ($status ?? 'pending'));
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array{items: array<int, array<string, mixed>>, pagination: array<string, mixed>}
     */
    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function unwrapUserRecord(array $item): array
    {
        foreach (['user', 'blocked_user', 'member', 'profile'] as $key) {
            if (isset($item[$key]) && is_array($item[$key])) {
                return array_merge($item, $item[$key]);
            }
        }

        return $item;
    }

    public function extractPaginatedList(array $response, string $itemsKey = 'data'): array
    {
        if ($response === []) {
            return $this->emptyPagination();
        }

        // Root-level list (e.g. /location/provinces).
        if (array_is_list($response)) {
            return [
                'items' => $response,
                'pagination' => $this->singlePageMeta(count($response)),
            ];
        }

        // Discovery list: { items, page, page_size, has_more }.
        if (isset($response['items']) && is_array($response['items']) && array_is_list($response['items'])) {
            return $this->paginationFromDiscoveryPage($response);
        }

        // Laravel API resource pagination: { data: [...], meta: { current_page, ... } }.
        if (isset($response['data']) && is_array($response['data']) && array_is_list($response['data'])) {
            $meta = is_array($response['meta'] ?? null) ? $response['meta'] : [];

            return [
                'items' => $response['data'],
                'pagination' => [
                    'current_page' => (int) ($meta['current_page'] ?? $response['current_page'] ?? 1),
                    'last_page' => (int) ($meta['last_page'] ?? $response['last_page'] ?? 1),
                    'per_page' => (int) ($meta['per_page'] ?? $response['per_page'] ?? max(1, count($response['data']))),
                    'total' => (int) ($meta['total'] ?? $response['total'] ?? count($response['data'])),
                ],
            ];
        }

        // Named collection keys used by some Core endpoints.
        foreach (['requests', 'users', 'blocks', 'transactions', 'provinces', 'cities'] as $key) {
            if (isset($response[$key]) && is_array($response[$key]) && array_is_list($response[$key])) {
                return [
                    'items' => $response[$key],
                    'pagination' => $this->singlePageMeta(count($response[$key])),
                ];
            }
        }

        $items = $response[$itemsKey] ?? null;

        if (is_array($items) && array_is_list($items)) {
            return [
                'items' => $items,
                'pagination' => $this->singlePageMeta(count($items)),
            ];
        }

        return $this->emptyPagination();
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function isVerified(array $profile): bool
    {
        if (isset($profile['is_verified'])) {
            return (bool) $profile['is_verified'];
        }

        $status = $profile['verification_status'] ?? null;

        return is_string($status) && strcasecmp($status, 'Verified') === 0;
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array{items: array<int, array<string, mixed>>, pagination: array<string, mixed>}
     */
    protected function paginationFromDiscoveryPage(array $page): array
    {
        $items = $page['items'];
        $currentPage = max(1, (int) ($page['page'] ?? 1));
        $perPage = max(1, (int) ($page['page_size'] ?? count($items)));
        $hasMore = (bool) ($page['has_more'] ?? false);

        return [
            'items' => $items,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $hasMore ? $currentPage + 1 : $currentPage,
                'per_page' => $perPage,
                'total' => $hasMore
                    ? ($currentPage * $perPage) + 1
                    : (($currentPage - 1) * $perPage) + count($items),
            ],
        ];
    }

    /** @return array{items: array<int, array<string, mixed>>, pagination: array<string, mixed>} */
    protected function emptyPagination(): array
    {
        return [
            'items' => [],
            'pagination' => $this->singlePageMeta(0),
        ];
    }

    /** @return array<string, int> */
    protected function singlePageMeta(int $total): array
    {
        return [
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => max(1, $total),
            'total' => $total,
        ];
    }
}
