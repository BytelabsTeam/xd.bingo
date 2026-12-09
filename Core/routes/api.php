<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountDeletionController;
use App\Http\Controllers\Api\AiMatchController;
use App\Http\Controllers\Api\AiOnboardingController;
use App\Http\Controllers\Api\AnonymousLinkController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ChatMediaController;
use App\Http\Controllers\Api\DevAttachTelegramController;
use App\Http\Controllers\Api\DevSeedLoginController;
use App\Http\Controllers\Api\DirectChatController;
use App\Http\Controllers\Api\IntegrationMemberTokenController;
use App\Http\Controllers\Api\IntegrationContractController;
use App\Http\Controllers\Api\IntegrationOpsController;
use App\Http\Controllers\Api\DirectRequestController;
use App\Http\Controllers\Api\DiscoveryController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\LikeController;
use App\Http\Controllers\Api\ProfileViewController;
use App\Http\Controllers\Api\MiniappBootstrapController;
use App\Http\Controllers\Api\MockPaymentController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OwnTagController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\PhoneAuthController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProfilePhotoController;
use App\Http\Controllers\Api\RandomMatchController;
use App\Http\Controllers\Api\RealtimeController;
use App\Http\Controllers\Api\RealtimeTokenController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\SafetyController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\TagPairMatchController;
use App\Http\Controllers\Api\VerificationController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\GamesController;
use App\Http\Controllers\Api\GeoController;
use App\Http\Controllers\Api\QuizBattleController;
use App\Http\Controllers\Api\QuizBattleMatchController;
use App\Http\Controllers\Api\TruthOrDareMatchController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/admin.php';

Route::prefix('auth/phone')->middleware('throttle:phone-otp')->group(function (): void {
    Route::post('send-code', [PhoneAuthController::class, 'sendCode']);
    Route::post('verify-code', [PhoneAuthController::class, 'verifyCode']);
    Route::post('register', [PhoneAuthController::class, 'register']);
});

Route::prefix('account')->group(function (): void {
    Route::post('login', [AccountController::class, 'login']);
    Route::put('platform-sync', [AccountController::class, 'platformSync'])
        ->middleware('auth.integration');
    Route::post('member-token', [IntegrationMemberTokenController::class, 'mint'])
        ->middleware(['auth.member', 'account.active', 'throttle:integration-member-token']);
    // Session bootstrap stays HTTP: SPA must load /account/me before Echo can connect (contract 5.0.0).
    Route::middleware(['auth.member', 'account.active', 'request.platform', 'member.api'])->group(function (): void {
        Route::post('logout', [AccountController::class, 'logout']);
        Route::get('me', [AccountController::class, 'me']);
        Route::put('active-platform', [AccountController::class, 'setActivePlatform']);
        Route::post('link-platform', [AccountController::class, 'linkPlatform']);
    });
});

Route::get('integration/contract', [IntegrationContractController::class, 'show']);

Route::prefix('integration')->middleware('auth.integration')->group(function (): void {
    Route::get('economy/revenue-report', [IntegrationOpsController::class, 'revenueReport']);
    Route::get('analytics/overview', [IntegrationOpsController::class, 'analyticsOverview']);
    Route::get('members/{user}/payments', [IntegrationOpsController::class, 'memberPayments']);
    Route::post('payments/{payment}/mark-paid', [IntegrationOpsController::class, 'markPaymentPaid']);
});

Route::post('realtime/token', [RealtimeTokenController::class, 'mint'])
    ->middleware(['auth.member', 'account.active', 'throttle:realtime-bridge-token']);

Route::get('dev/seed-logins', [DevSeedLoginController::class, 'index']);
Route::post('dev/attach-telegram', DevAttachTelegramController::class);

Route::get('location/provinces', [LocationController::class, 'provinces']);
Route::get('location/cities', [LocationController::class, 'cities']);

Route::get('chat/media/{encodedRef}', [ChatMediaController::class, 'serve']);

// Public payment gateway webhooks (server-to-server). Secured by the secret
// {token} path segment configured in the gateway dashboard URL. The mock
// webhook mirrors the BluePay one so the local simulator exercises the same
// handleWebhook() path instead of a separate code path.
Route::post('payments/webhook/blupay/{token}', [PaymentWebhookController::class, 'blupay']);
Route::post('payments/webhook/mock/{token}', [PaymentWebhookController::class, 'mock']);

// Local-only mock checkout page (only responds for Mock-gateway payments, which
// do not exist in production where the default gateway is Blupay). The page
// posts the simulated outcome to the mock webhook above.
Route::get('payments/mock/{payment}', [MockPaymentController::class, 'show']);

Route::prefix('anonymous-link')->group(function (): void {
    Route::get('resolve', [AnonymousLinkController::class, 'resolve']);
    Route::post('send', [AnonymousLinkController::class, 'send'])
        ->middleware('throttle:anonymous-link');
});

Route::middleware(['auth.member', 'account.active', 'request.platform', 'member.api'])->group(function (): void {
    // HTTP allowlist (multipart, payments initiate, push, realtime config, chat send) — contract 5.0.0 / 5.16.0
    Route::post('profile/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::post('profile/photos', [ProfilePhotoController::class, 'store']);
    Route::post('profile/photos/primary', [ProfilePhotoController::class, 'storePrimary']);
    Route::post('profile/photos/detect-faces', [ProfilePhotoController::class, 'detectFaces']);
    // Catalog for profile more-info chips — HTTP + WS RPC (SPA loads before/without relying on WS).
    Route::get('profile/more-info/options', [ProfileController::class, 'moreInfoOptions']);
    Route::post('ai-onboarding/photos', [AiOnboardingController::class, 'uploadPhoto'])
        ->middleware('throttle:ai-onboarding');
    Route::post('chat/media', [ChatMediaController::class, 'upload']);
    Route::post('chat/media/urls', [ChatMediaController::class, 'urls']);
    // Contract 5.16.0: webhook bots / integrators may REST-send; Mini Apps must use WS client-send-message.
    Route::post('chat/messages', [ChatController::class, 'sendMessage']);
    Route::post('plans/purchase/initiate', [PlanController::class, 'initiatePurchase'])
        ->middleware('throttle:payment-initiate');
    Route::post('push-subscriptions', [PushSubscriptionController::class, 'store']);
    Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy']);
    Route::get('realtime/config', [RealtimeController::class, 'config']);
});

Route::middleware(['auth.member', 'account.active', 'request.platform', 'member.api', 'member.http.retired'])->group(function (): void {
    Route::get('miniapp/bootstrap', [MiniappBootstrapController::class, 'show']);

    Route::prefix('ai-onboarding')->middleware('throttle:ai-onboarding')->group(function (): void {
        Route::post('start', [AiOnboardingController::class, 'start']);
        Route::post('restart', [AiOnboardingController::class, 'restart']);
        Route::post('full-restart', [AiOnboardingController::class, 'fullRestart']);
        Route::post('messages', [AiOnboardingController::class, 'sendMessage']);
        Route::get('status', [AiOnboardingController::class, 'status']);
        Route::post('complete', [AiOnboardingController::class, 'complete']);
        Route::post('match-feedback', [AiOnboardingController::class, 'matchFeedback']);
        Route::post('photos/skip', [AiOnboardingController::class, 'skipPhoto']);
        Route::delete('photos/{photo}', [AiOnboardingController::class, 'deletePhoto']);
        Route::post('photos/{photo}/primary', [AiOnboardingController::class, 'setPrimaryPhoto']);
    });

    Route::prefix('profile')->group(function (): void {
        Route::get('/', [ProfileController::class, 'get']);
        Route::put('/', [ProfileController::class, 'update']);
        Route::post('complete-onboarding', [ProfileController::class, 'completeOnboarding']);

        Route::get('desired-tags', [ProfileController::class, 'getDesiredTags']);
        Route::put('desired-tags', [ProfileController::class, 'updateDesiredTags']);

        Route::get('photos', [ProfilePhotoController::class, 'index']);
        Route::put('photos/reorder', [ProfilePhotoController::class, 'reorder']);
        Route::delete('photos/{photo}', [ProfilePhotoController::class, 'destroy']);
        Route::post('photos/{photo}/primary', [ProfilePhotoController::class, 'setPrimary']);

        // Numeric only — otherwise strings like "desired-tags" / "photos" bind as User and 404 ModelNotFound.
        Route::get('{user}', [ProfileController::class, 'getPublic'])->whereNumber('user');
    });

    Route::get('own-tags', [OwnTagController::class, 'index']);

    Route::prefix('verification')->group(function (): void {
        Route::post('start', [VerificationController::class, 'start']);
        Route::post('submit', [VerificationController::class, 'submit']);
        Route::get('status', [VerificationController::class, 'status']);
    });

    Route::prefix('safety')->group(function (): void {
        Route::post('blocks', [SafetyController::class, 'block']);
        Route::get('blocks', [SafetyController::class, 'list']);
        Route::delete('blocks/{user}', [SafetyController::class, 'unblock']);
    });

    Route::prefix('plans')->group(function (): void {
        Route::get('/', [PlanController::class, 'index']);
        Route::get('me', [PlanController::class, 'me']);
        Route::get('purchase/{payment}', [PlanController::class, 'purchaseStatus']);
        Route::post('purchase/{payment}/cancel', [PlanController::class, 'cancelPurchase'])
            ->middleware('throttle:payment-initiate');
    });

    Route::prefix('discovery')->group(function (): void {
        Route::get('meta', [DiscoveryController::class, 'meta']);
        Route::get('list', [DiscoveryController::class, 'list']);
        Route::put('filters', [DiscoveryController::class, 'updateFilters']);
        Route::post('exhausted', [DiscoveryController::class, 'exhausted'])
            ->middleware('throttle:30,1');
        Route::post('seen', [DiscoveryController::class, 'seen'])
            ->middleware('throttle:60,1');
        Route::post('report', [DiscoveryController::class, 'report'])
            ->middleware('throttle:20,1');
        Route::post('boost', [DiscoveryController::class, 'boost'])
            ->middleware('throttle:30,1');
    });

    Route::prefix('ai-match')->group(function (): void {
        Route::get('meta', [AiMatchController::class, 'meta']);
        Route::get('list', [AiMatchController::class, 'list']);
        Route::get('profile/{user}', [AiMatchController::class, 'profile'])->whereNumber('user');
        Route::post('unlock', [AiMatchController::class, 'unlock']);
    });

    Route::prefix('tag-pair-match')->group(function (): void {
        Route::get('meta', [TagPairMatchController::class, 'meta']);
        Route::post('find', [TagPairMatchController::class, 'find']);
        Route::post('runs/{run}/compatibility', [TagPairMatchController::class, 'compatibility']);
    });

    Route::prefix('likes')->group(function (): void {
        Route::get('meta', [LikeController::class, 'meta']);
        Route::get('received', [LikeController::class, 'received']);
        Route::post('/', [LikeController::class, 'store']);
        Route::post('unlock', [LikeController::class, 'unlock']);
    });

    Route::prefix('profile-views')->group(function (): void {
        Route::get('meta', [ProfileViewController::class, 'meta']);
        Route::get('received', [ProfileViewController::class, 'received']);
        Route::post('/', [ProfileViewController::class, 'store']);
        Route::post('unlock', [ProfileViewController::class, 'unlock']);
    });

    Route::prefix('direct-chat')->group(function (): void {
        Route::post('messages', [DirectChatController::class, 'sendMessage']);
        Route::post('sessions/{session}/accept', [DirectChatController::class, 'accept']);
        Route::post('sessions/{session}/reject', [DirectChatController::class, 'reject']);
    });

    Route::prefix('support')->group(function (): void {
        Route::get('session', [SupportController::class, 'session']);
        Route::post('messages', [SupportController::class, 'sendMessage']);
        Route::get('sessions', [SupportController::class, 'listSessions']);
    });

    Route::prefix('chat-requests')->group(function (): void {
        Route::post('/', [DirectRequestController::class, 'send']);
        Route::get('incoming', [DirectRequestController::class, 'incoming']);
        Route::get('outgoing', [DirectRequestController::class, 'outgoing']);
        Route::get('pending', [DirectRequestController::class, 'pending']);
        Route::get('{chatRequest}', [DirectRequestController::class, 'show']);
        Route::post('{chatRequest}/accept', [DirectRequestController::class, 'accept']);
        Route::post('{chatRequest}/reject', [DirectRequestController::class, 'reject']);
        Route::post('{chatRequest}/cancel', [DirectRequestController::class, 'cancel']);
    });

    Route::prefix('random-match')->group(function (): void {
        Route::post('join', [RandomMatchController::class, 'joinQueue']);
        Route::post('leave', [RandomMatchController::class, 'leaveQueue']);
        Route::get('status', [RandomMatchController::class, 'status']);
        Route::post('reveal', [RandomMatchController::class, 'revealPartnerProfile']);
    });

    Route::prefix('truth-or-dare-match')->group(function (): void {
        Route::post('join', [TruthOrDareMatchController::class, 'join']);
        Route::post('leave', [TruthOrDareMatchController::class, 'leave']);
        Route::get('status', [TruthOrDareMatchController::class, 'status']);
    });

    Route::prefix('quiz-battle-match')->group(function (): void {
        Route::post('join', [QuizBattleMatchController::class, 'join']);
        Route::post('leave', [QuizBattleMatchController::class, 'leave']);
        Route::get('status', [QuizBattleMatchController::class, 'status']);
    });

    Route::prefix('games')->group(function (): void {
        Route::get('/', [GamesController::class, 'catalog']);
        Route::get('truth-or-dare/categories', [GamesController::class, 'categories']);
        Route::get('quiz-battle/categories', [QuizBattleController::class, 'categories']);
        Route::get('quiz-battle/sessions', [QuizBattleController::class, 'sessions']);
        Route::get('quiz-battle/sessions/{gameSession}', [QuizBattleController::class, 'show']);
        Route::post('quiz-battle/sessions/{gameSession}/action', [QuizBattleController::class, 'actionByGame']);
    });

    Route::prefix('chat')->group(function (): void {
        Route::get('active', [ChatController::class, 'getActive']);
        Route::get('sessions', [ChatController::class, 'listSessions']);
        Route::get('sessions/{session}', [ChatController::class, 'showSession']);
        Route::post('sessions/{session}/pin', [ChatController::class, 'pinSession']);
        Route::delete('sessions/{session}/pin', [ChatController::class, 'unpinSession']);
        Route::post('sessions/{session}/mute', [ChatController::class, 'muteSession']);
        Route::delete('sessions/{session}/mute', [ChatController::class, 'unmuteSession']);
        Route::post('sessions/{session}/unmatch', [ChatController::class, 'unmatchSession']);
        Route::get('messages', [ChatController::class, 'listMessages']);
        Route::delete('messages/by-client', [ChatController::class, 'deleteMessageByClientId']);
        Route::delete('messages/{message}', [ChatController::class, 'deleteMessage']);
        Route::patch('messages/by-client', [ChatController::class, 'editMessageByClientId']);
        Route::patch('messages/{message}', [ChatController::class, 'editMessage']);
        Route::put('messages/{message}/reactions', [ChatController::class, 'setMessageReaction']);
        Route::delete('messages/{message}/reactions', [ChatController::class, 'removeMessageReaction']);
        Route::post('messages/{message}/media-view/open', [ChatController::class, 'openMediaView']);
        Route::post('messages/{message}/media-view/close', [ChatController::class, 'closeMediaView']);
        Route::post('sessions/{session}/read', [ChatController::class, 'markSessionRead']);
        Route::post('sessions/{session}/ai/suggest-reply', [ChatController::class, 'suggestReply']);
        Route::post('share-profile', [ChatController::class, 'shareProfile']);
        Route::get('sessions/{session}/games/active', [GamesController::class, 'activeGame']);
        Route::post('sessions/{session}/games/truth-or-dare/start', [GamesController::class, 'start']);
        Route::post('sessions/{session}/games/truth-or-dare/action', [GamesController::class, 'action']);
        Route::post('sessions/{session}/games/truth-or-dare/ai-generate-question', [GamesController::class, 'aiGenerateQuestion']);
        Route::post('sessions/{session}/games/truth-or-dare/end', [GamesController::class, 'end']);
        Route::post('sessions/{session}/games/quiz-battle/start', [QuizBattleController::class, 'start']);
        Route::post('sessions/{session}/games/quiz-battle/action', [QuizBattleController::class, 'action']);
    });

    Route::prefix('referral')->group(function (): void {
        Route::get('code', [ReferralController::class, 'code']);
        Route::post('apply', [ReferralController::class, 'apply']);
        Route::get('invites', [ReferralController::class, 'invites']);
        Route::get('rewards-summary', [ReferralController::class, 'rewardsSummary']);
    });

    Route::prefix('anonymous-link')->group(function (): void {
        Route::get('my-link', [AnonymousLinkController::class, 'myLink']);
        Route::get('inbox', [AnonymousLinkController::class, 'inbox']);
        Route::get('outbox', [AnonymousLinkController::class, 'outbox']);
        Route::get('threads/{thread}', [AnonymousLinkController::class, 'thread']);
        Route::post('messages/{message}/view', [AnonymousLinkController::class, 'viewMessage']);
        Route::post('messages/{message}/like', [AnonymousLinkController::class, 'like']);
        Route::post('threads/{thread}/reply', [AnonymousLinkController::class, 'reply']);
        Route::post('blocks', [AnonymousLinkController::class, 'block']);
        Route::get('blocks', [AnonymousLinkController::class, 'listBlocked']);
        Route::delete('blocks/{senderKey}', [AnonymousLinkController::class, 'unblock']);
    });

    Route::prefix('notifications')->group(function (): void {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('{notification}/read', [NotificationController::class, 'markRead']);
        Route::get('preferences', [NotificationController::class, 'preferences']);
        Route::put('preferences', [NotificationController::class, 'updatePreferences']);
    });

    Route::get('settings', [SettingsController::class, 'get']);
    Route::put('settings', [SettingsController::class, 'update']);

    Route::prefix('geo')->group(function (): void {
        Route::get('me', [GeoController::class, 'show']);
        Route::put('me', [GeoController::class, 'upsert']);
        Route::delete('me', [GeoController::class, 'destroy']);
    });

    Route::prefix('account')->group(function (): void {
        Route::get('deletion-survey', [AccountDeletionController::class, 'survey']);
        Route::post('delete', [AccountDeletionController::class, 'delete']);
    });
});
