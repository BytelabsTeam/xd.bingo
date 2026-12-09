<?php

namespace App\Services\Admin;

use App\Enums\BroadcastStatus;
use App\Enums\MediaKind;
use App\Http\Resources\AdminBroadcastResource;
use App\Jobs\DeliverSystemBroadcastJob;
use App\Models\SystemBroadcast;
use App\Models\User;
use App\Services\Chat\ChatMediaService;
use Carbon\CarbonInterface;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class AdminBroadcastService
{
    public function __construct(
        private readonly AdminBroadcastAudienceQuery $audience,
        private readonly AdminMessageDeliveryService $delivery,
        private readonly ChatMediaService $chatMedia,
    ) {}

    /** @return AnonymousResourceCollection<int, AdminBroadcastResource> */
    public function list(int $perPage = 20): AnonymousResourceCollection
    {
        $paginator = SystemBroadcast::query()
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return AdminBroadcastResource::collection($paginator);
    }

    /**
     * @param  array<string, mixed>  $segment
     */
    public function previewCount(array $segment): int
    {
        return $this->audience->count($this->normalizeSegment($segment));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $admin = null): AdminBroadcastResource
    {
        $body = trim((string) ($data['body'] ?? ''));
        $title = isset($data['title']) ? trim((string) $data['title']) : '';
        if ($title === '') {
            $title = Str::limit($body, 80, '…');
        }

        $segment = $this->normalizeSegment($data['segment'] ?? []);
        $mediaRef = isset($data['media_ref']) ? (string) $data['media_ref'] : null;
        $mediaKind = null;
        $mediaMime = null;

        if ($mediaRef !== null && $mediaRef !== '') {
            if (! $this->chatMedia->exists($mediaRef)) {
                throw new \App\Exceptions\BusinessRuleException(
                    'Broadcast media was not found.',
                    \App\Support\ApiErrorCode::AdminBroadcastMediaNotFound,
                );
            }
            $mediaMime = $this->chatMedia->mimeType($mediaRef);
            $mediaKind = str_starts_with((string) $mediaMime, 'video/')
                ? MediaKind::Video
                : MediaKind::Image;
        } else {
            $mediaRef = null;
        }

        $scheduledAt = isset($data['scheduled_at']) && $data['scheduled_at'] !== null
            ? \Illuminate\Support\Carbon::parse($data['scheduled_at'])
            : null;

        $broadcast = SystemBroadcast::query()->create([
            'title' => $title,
            'body' => $body,
            'media_ref' => $mediaRef,
            'media_kind' => $mediaKind,
            'media_mime' => $mediaMime,
            'segment' => $segment,
            'status' => BroadcastStatus::Pending,
            'created_by' => $admin?->id,
            'scheduled_at' => $scheduledAt,
        ]);

        $this->dispatchDelivery($broadcast->id, $scheduledAt);

        return new AdminBroadcastResource($broadcast->fresh());
    }

    public function dispatchDelivery(int $broadcastId, ?CarbonInterface $scheduledAt = null): void
    {
        $job = DeliverSystemBroadcastJob::dispatch($broadcastId);

        if ($scheduledAt !== null && $scheduledAt->isFuture()) {
            $job->delay($scheduledAt);
        }
    }

    /**
     * @param  array<string, mixed>|null  $segment
     * @return array<string, mixed>
     */
    public function normalizeSegment(?array $segment): array
    {
        $segment ??= [];

        $inactive = isset($segment['inactive_for_days']) && is_numeric($segment['inactive_for_days'])
            ? max(1, (int) $segment['inactive_for_days'])
            : null;
        $activeWithin = isset($segment['active_within_days']) && is_numeric($segment['active_within_days'])
            ? max(1, (int) $segment['active_within_days'])
            : null;

        // Prefer inactive filter when both are somehow provided.
        if ($inactive !== null) {
            $activeWithin = null;
        }

        $onboarding = $segment['onboarding_completed'] ?? null;
        if ($onboarding !== null) {
            $onboarding = (bool) $onboarding;
        }

        return [
            'inactive_for_days' => $inactive,
            'active_within_days' => $activeWithin,
            'onboarding_completed' => $onboarding,
            'exclude_banned' => array_key_exists('exclude_banned', $segment)
                ? (bool) $segment['exclude_banned']
                : true,
            'exclude_deleted' => array_key_exists('exclude_deleted', $segment)
                ? (bool) $segment['exclude_deleted']
                : true,
            'exclude_suspended' => array_key_exists('exclude_suspended', $segment)
                ? (bool) $segment['exclude_suspended']
                : true,
        ];
    }
}
