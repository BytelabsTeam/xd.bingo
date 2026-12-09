<?php

use App\Enums\ChatProductLine;
use App\Models\ChatSession;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ChatSession::query()
            ->where('product_line', ChatProductLine::DirectChat)
            ->orderBy('id')
            ->chunkById(200, function ($sessions): void {
                foreach ($sessions as $session) {
                    $metadata = is_array($session->metadata) ? $session->metadata : [];
                    if (isset($metadata['direct_chat_gate']['status'])) {
                        continue;
                    }

                    $metadata['direct_chat_gate'] = [
                        'status' => 'accepted',
                        'initiator_id' => null,
                        'accepted_at' => null,
                        'rejected_at' => null,
                    ];
                    $session->forceFill(['metadata' => $metadata])->save();
                }
            });
    }

    public function down(): void
    {
        // Intentionally no-op: grandfathered gate metadata is safe to leave.
    }
};
