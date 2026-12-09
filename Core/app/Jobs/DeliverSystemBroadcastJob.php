<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Enums\BroadcastStatus;
use App\Models\SystemBroadcast;
use App\Services\Admin\AdminBroadcastAudienceQuery;
use App\Services\Admin\AdminMessageDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverSystemBroadcastJob implements ShouldQueue
{
    use Queueable;

    private const CHUNK_SIZE = 100;

    public function __construct(
        public readonly int $broadcastId,
    ) {
        $this->onQueue(ActionQueue::AdminBroadcastDeliver->value);
    }

    public function handle(
        AdminBroadcastAudienceQuery $audience,
        AdminMessageDeliveryService $delivery,
    ): void {
        $broadcast = SystemBroadcast::query()->find($this->broadcastId);

        if ($broadcast === null) {
            return;
        }

        if ($broadcast->status !== BroadcastStatus::Pending) {
            return;
        }

        if ($broadcast->scheduled_at !== null && $broadcast->scheduled_at->isFuture()) {
            self::dispatch($this->broadcastId)->delay($broadcast->scheduled_at);

            return;
        }

        $claimed = SystemBroadcast::query()
            ->where('id', $broadcast->id)
            ->where('status', BroadcastStatus::Pending->value)
            ->update(['status' => BroadcastStatus::Sending->value]);

        if ($claimed === 0) {
            return;
        }

        $broadcast->refresh();

        $segment = is_array($broadcast->segment) ? $broadcast->segment : [];
        $query = $audience->query($segment);

        $recipientCount = (clone $query)->count();
        $broadcast->update(['recipient_count' => $recipientCount]);

        $sent = 0;
        $failed = 0;

        $query->chunkById(self::CHUNK_SIZE, function ($users) use ($broadcast, $delivery, &$sent, &$failed): void {
            foreach ($users as $user) {
                $result = $delivery->sendToUser(
                    $user,
                    $broadcast->body,
                    $broadcast->media_ref,
                    $broadcast->id,
                    queueOnly: true,
                    throwOnFailure: false,
                );

                if ($delivery->isSuccessfulDelivery($result['status'])) {
                    $sent++;
                } else {
                    $failed++;
                }
            }

            $broadcast->update([
                'sent_count' => $sent,
                'failed_count' => $failed,
            ]);
        });

        $finalStatus = $sent === 0 && $recipientCount > 0
            ? BroadcastStatus::Failed
            : BroadcastStatus::Sent;

        if ($recipientCount === 0) {
            $finalStatus = BroadcastStatus::Sent;
        }

        $broadcast->update([
            'status' => $finalStatus,
            'sent_count' => $sent,
            'failed_count' => $failed,
            'sent_at' => now(),
        ]);
    }
}
