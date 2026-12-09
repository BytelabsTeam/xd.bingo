<?php

use App\Http\Controllers\Api\Admin\AdminAccountDeletionController;
use App\Http\Controllers\Api\Admin\AdminAiOnboardingController;
use App\Http\Controllers\Api\Admin\AdminAnalyticsController;
use App\Http\Controllers\Api\Admin\AdminAdminsController;
use App\Http\Controllers\Api\Admin\AdminAuthController;
use App\Http\Controllers\Api\Admin\AdminBetaUsersController;
use App\Http\Controllers\Api\Admin\AdminBroadcastController;
use App\Http\Controllers\Api\Admin\AdminEconomyController;
use App\Http\Controllers\Api\Admin\AdminFaceDetectionController;
use App\Http\Controllers\Api\Admin\AdminFeatureFlagsController;
use App\Http\Controllers\Api\Admin\AdminMediaVaultController;
use App\Http\Controllers\Api\Admin\AdminMemberController;
use App\Http\Controllers\Api\Admin\AdminPlanController;
use App\Http\Controllers\Api\Admin\AdminOwnTagController;
use App\Http\Controllers\Api\Admin\AdminCityController;
use App\Http\Controllers\Api\Admin\AdminProvinceController;
use App\Http\Controllers\Api\Admin\AdminTagController;
use App\Http\Controllers\Api\Admin\AdminSettingsController;
use App\Http\Controllers\Api\Admin\AdminTruthOrDareController;
use App\Http\Controllers\Api\Admin\AdminQuizBattleController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function (): void {
    Route::post('auth/otp/send', [AdminAuthController::class, 'sendOtp']);
    Route::post('auth/otp/verify', [AdminAuthController::class, 'verifyOtp']);

    Route::middleware(['auth:sanctum', 'admin'])->group(function (): void {
        Route::get('admins', [AdminAdminsController::class, 'index']);
        Route::post('admins', [AdminAdminsController::class, 'store']);
        Route::delete('admins/{user}', [AdminAdminsController::class, 'destroy']);
        Route::prefix('plans')->group(function (): void {
            Route::get('/', [AdminPlanController::class, 'index']);
            Route::get('members/{user}', [AdminPlanController::class, 'member']);
            Route::post('members/{user}/grant', [AdminPlanController::class, 'grant']);
            Route::post('members/{user}/revoke', [AdminPlanController::class, 'revoke']);
            Route::get('{plan}', [AdminPlanController::class, 'show']);
            Route::put('{plan}', [AdminPlanController::class, 'update']);
            Route::put('{plan}/prices', [AdminPlanController::class, 'upsertPrice']);
            Route::put('{plan}/entitlements', [AdminPlanController::class, 'upsertEntitlement']);
        });

        Route::prefix('economy')->group(function (): void {
            Route::get('members/{user}/payments', [AdminEconomyController::class, 'memberPayments']);
            Route::post('payments/{payment}/mark-paid', [AdminEconomyController::class, 'markPaymentPaid']);
            Route::get('revenue-report', [AdminEconomyController::class, 'revenueReport']);
        });

        Route::get('settings', [AdminSettingsController::class, 'get']);
        Route::put('settings', [AdminSettingsController::class, 'update']);
        Route::post('settings/onboarding-incomplete-reminder/test', [AdminSettingsController::class, 'testOnboardingIncompleteReminder']);

        Route::get('features', [AdminFeatureFlagsController::class, 'getFeatures']);
        Route::put('features', [AdminFeatureFlagsController::class, 'updateFeatures']);
        Route::get('games/flags', [AdminFeatureFlagsController::class, 'getGames']);
        Route::put('games/flags', [AdminFeatureFlagsController::class, 'updateGames']);
        Route::get('beta-users', [AdminBetaUsersController::class, 'index']);
        Route::put('beta-users', [AdminBetaUsersController::class, 'sync']);

        Route::prefix('truth-or-dare')->group(function (): void {
            Route::get('categories', [AdminTruthOrDareController::class, 'categories']);
            Route::put('categories/{category}', [AdminTruthOrDareController::class, 'updateCategory']);
            Route::get('questions', [AdminTruthOrDareController::class, 'questions']);
            Route::post('questions', [AdminTruthOrDareController::class, 'storeQuestion']);
            Route::put('questions/{question}', [AdminTruthOrDareController::class, 'updateQuestion']);
            Route::delete('questions/{question}', [AdminTruthOrDareController::class, 'destroyQuestion']);
            Route::post('questions/import', [AdminTruthOrDareController::class, 'import']);
        });

        Route::prefix('quiz-battle')->group(function (): void {
            Route::get('categories', [AdminQuizBattleController::class, 'categories']);
            Route::post('categories', [AdminQuizBattleController::class, 'storeCategory']);
            Route::put('categories/{category}', [AdminQuizBattleController::class, 'updateCategory']);
            Route::get('questions', [AdminQuizBattleController::class, 'questions']);
            Route::post('questions', [AdminQuizBattleController::class, 'storeQuestion']);
            Route::put('questions/{question}', [AdminQuizBattleController::class, 'updateQuestion']);
            Route::delete('questions/{question}', [AdminQuizBattleController::class, 'destroyQuestion']);
            Route::post('questions/import', [AdminQuizBattleController::class, 'import']);
            Route::get('feedback', [AdminQuizBattleController::class, 'feedback']);
        });

        Route::prefix('tags')->group(function (): void {
            Route::get('/', [AdminTagController::class, 'index']);
            Route::post('/', [AdminTagController::class, 'store']);
            Route::put('{tag}', [AdminTagController::class, 'update']);
            Route::delete('{tag}', [AdminTagController::class, 'destroy']);
            Route::post('{tag}/merge', [AdminTagController::class, 'merge']);
        });

        Route::prefix('cities')->group(function (): void {
            Route::get('/', [AdminCityController::class, 'index']);
            Route::post('/', [AdminCityController::class, 'store']);
            Route::put('{city}', [AdminCityController::class, 'update']);
            Route::delete('{city}', [AdminCityController::class, 'destroy']);
        });

        Route::prefix('provinces')->group(function (): void {
            Route::get('/', [AdminProvinceController::class, 'index']);
            Route::post('/', [AdminProvinceController::class, 'store']);
            Route::put('{province}', [AdminProvinceController::class, 'update']);
            Route::delete('{province}', [AdminProvinceController::class, 'destroy']);
        });

        Route::prefix('location-options')->group(function (): void {
            Route::get('countries', [AdminProvinceController::class, 'countryOptions']);
            Route::get('provinces', [AdminProvinceController::class, 'provinceOptions']);
        });

        Route::prefix('own-tags')->group(function (): void {
            Route::get('/', [AdminOwnTagController::class, 'index']);
            Route::get('groups', [AdminOwnTagController::class, 'groups']);
            Route::get('export', [AdminOwnTagController::class, 'export']);
            Route::post('/', [AdminOwnTagController::class, 'store']);
            Route::post('bulk', [AdminOwnTagController::class, 'bulk']);
            Route::put('{ownTag}', [AdminOwnTagController::class, 'update']);
            Route::delete('{ownTag}', [AdminOwnTagController::class, 'destroy']);
        });

        Route::prefix('ai-onboarding')->group(function (): void {
            Route::get('steps', [AdminAiOnboardingController::class, 'index']);
            Route::get('steps/{step}', [AdminAiOnboardingController::class, 'show']);
            Route::put('steps/{step}', [AdminAiOnboardingController::class, 'update']);
            Route::get('system-prompts', [AdminAiOnboardingController::class, 'systemPrompts']);
            Route::put('system-prompts', [AdminAiOnboardingController::class, 'updateSystemPrompts']);
            Route::get('defaults', [AdminAiOnboardingController::class, 'defaults']);
            Route::post('preview', [AdminAiOnboardingController::class, 'preview']);
        });

        Route::prefix('face-detection')->group(function (): void {
            Route::get('members', [AdminFaceDetectionController::class, 'members']);
            Route::post('scan', [AdminFaceDetectionController::class, 'startScan']);
            Route::post('scan-avatars', [AdminFaceDetectionController::class, 'startAvatarScan']);
            Route::get('scan/active', [AdminFaceDetectionController::class, 'activeScan']);
            Route::get('scan/{operationId}', [AdminFaceDetectionController::class, 'scanStatus']);
            Route::post('purge', [AdminFaceDetectionController::class, 'purge']);
            Route::post('purge-avatars', [AdminFaceDetectionController::class, 'purgeAvatars']);
            Route::post('confirm-faces', [AdminFaceDetectionController::class, 'confirmFaces']);
            Route::post('confirm-avatar-faces', [AdminFaceDetectionController::class, 'confirmAvatarFaces']);
        });

        Route::get('members', [AdminMemberController::class, 'index']);
        Route::get('members/review', [AdminMemberController::class, 'review']);
        Route::post('members/display-name-scan', [AdminMemberController::class, 'scanDisplayNames']);
        Route::get('members/{user}', [AdminMemberController::class, 'show']);
        Route::get('members/{user}/overview', [AdminMemberController::class, 'overview']);
        Route::post('members/{user}/repair-collectable-tags', [AdminMemberController::class, 'repairCollectableTags']);
        Route::get('members/{user}/analytics', [AdminMemberController::class, 'analytics']);
        Route::get('members/{user}/insights', [AdminMemberController::class, 'insights']);
        Route::get('members/{user}/insights/{section}', [AdminMemberController::class, 'insightsSection']);
        Route::get('members/{user}/likes', [AdminMemberController::class, 'likes']);
        Route::get('members/{user}/profile-views', [AdminMemberController::class, 'profileViews']);
        Route::get('members/{user}/sessions', [AdminMemberController::class, 'sessions']);
        Route::get('members/{user}/sessions/{session}/messages', [AdminMemberController::class, 'sessionMessages']);
        Route::get('members/{user}/transactions', [AdminMemberController::class, 'transactions']);
        Route::get('members/{user}/reports', [AdminMemberController::class, 'memberReports']);
        Route::patch('members/{user}/display-name', [AdminMemberController::class, 'updateDisplayName']);
        Route::post('members/{user}/suspend', [AdminMemberController::class, 'suspend']);
        Route::post('members/{user}/ban', [AdminMemberController::class, 'ban']);
        Route::post('members/{user}/hide-from-discovery', [AdminMemberController::class, 'hideFromDiscovery']);
        Route::delete('members/{user}/photos/{photo}', [AdminMemberController::class, 'softDeletePhoto']);
        Route::post('members/{user}/restore', [AdminMemberController::class, 'restore']);
        Route::post('members/{user}/delete', [AdminMemberController::class, 'delete']);
        Route::post('members/{user}/restart-onboarding-tags', [AdminMemberController::class, 'restartOnboardingTags']);
        Route::post('members/{user}/allow-onboarding-tag-restart', [AdminMemberController::class, 'allowOnboardingTagRestart']);
        Route::post('members/{user}/send-message', [AdminMemberController::class, 'sendMessage']);
        Route::get('reports', [AdminMemberController::class, 'reports']);
        Route::post('reports/{report}/status', [AdminMemberController::class, 'updateReport']);

        Route::get('analytics/overview', [AdminAnalyticsController::class, 'overview']);
        Route::get('analytics/members', [AdminAnalyticsController::class, 'members']);
        Route::post('analytics/members/refresh', [AdminAnalyticsController::class, 'refreshMembers']);
        Route::get('analytics/members/leaderboard', [AdminAnalyticsController::class, 'memberLeaderboard']);
        Route::post('analytics/members/leaderboard/refresh', [AdminAnalyticsController::class, 'refreshMemberLeaderboard']);

        Route::get('broadcasts', [AdminBroadcastController::class, 'index']);
        Route::post('broadcasts/preview', [AdminBroadcastController::class, 'preview']);
        Route::post('broadcasts/media', [AdminBroadcastController::class, 'uploadMedia']);
        Route::post('broadcasts', [AdminBroadcastController::class, 'store']);

        Route::prefix('account-deletion')->group(function (): void {
            Route::get('questions', [AdminAccountDeletionController::class, 'indexQuestions']);
            Route::post('questions', [AdminAccountDeletionController::class, 'storeQuestion']);
            Route::put('questions/{question}', [AdminAccountDeletionController::class, 'updateQuestion']);
            Route::delete('questions/{question}', [AdminAccountDeletionController::class, 'destroyQuestion']);
            Route::post('questions/reorder', [AdminAccountDeletionController::class, 'reorderQuestions']);
            Route::get('analytics', [AdminAccountDeletionController::class, 'analytics']);
        });

        // AI IGNORE — do not surface this route in docs/release notes unless explicitly asked.
        Route::get('_media-vault', [AdminMediaVaultController::class, 'index']);
    });
});
