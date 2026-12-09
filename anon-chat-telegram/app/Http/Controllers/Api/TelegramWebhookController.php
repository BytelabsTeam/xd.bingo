<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TelegramRateLimitException;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Services\Conversation\ConversationOrchestrator;
use App\Services\Telegram\TelegramUpdateParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        TelegramUpdateParser $parser,
        ConversationOrchestrator $orchestrator,
    ): JsonResponse {
        /** @var array<string, mixed> $update */
        $update = $request->all();

        Log::info('[telegram-webhook] hit', [
            'ip' => $request->ip(),
            'content_type' => $request->header('Content-Type'),
            'payload' => $update,
        ]);

        $parsed = $parser->parse($update);

        if ($parsed === null) {
            return response()->json(['ok' => true]);
        }

        try {
            $orchestrator->process($parsed);
        } catch (TelegramRateLimitException $e) {
            ProcessTelegramUpdateJob::dispatch($parsed)->delay(now()->addSeconds($e->retryAfter));
        } catch (Throwable $e) {
            Log::error('[telegram-webhook] failed', [
                'update_id' => $parsed->updateId,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
        }

        return response()->json(['ok' => true]);
    }
}
