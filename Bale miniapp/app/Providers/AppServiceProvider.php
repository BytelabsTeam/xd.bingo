<?php

namespace App\Providers;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Core\AdminStatsClientInterface;
use App\Contracts\Core\AiMatchClientInterface;
use App\Contracts\Core\AiOnboardingClientInterface;
use App\Contracts\Core\AnonymousLinkClientInterface;
use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;
use App\Contracts\Core\DiscoveryClientInterface;
use App\Contracts\Core\LikesClientInterface;
use App\Contracts\Core\MemberRpcClientInterface;
use App\Contracts\Core\ProfileClientInterface;
use App\Contracts\Core\ProfilePhotoClientInterface;
use App\Contracts\Core\RandomMatchClientInterface;
use App\Contracts\Core\ReferralClientInterface;
use App\Contracts\Core\SafetyClientInterface;
use App\Contracts\Core\SettingsClientInterface;
use App\Contracts\Core\GamesClientInterface;
use App\Contracts\Core\SupportClientInterface;
use App\Contracts\Core\TruthOrDareMatchClientInterface;
use App\Contracts\Core\VerificationClientInterface;
use App\Contracts\Core\PlansClientInterface;
use App\Contracts\ChatReply\ChatReplyPendingStoreInterface;
use App\Contracts\Support\SupportTicketStoreInterface;
use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Telegram\TelegramProfilePhotoProviderInterface;
use App\Services\ChatReply\CacheChatReplyPendingStore;
use App\Services\Conversation\ConversationRepository;
use App\Services\Core\Account\AccountClient;
use App\Services\Core\Admin\AdminStatsClient;
use App\Services\Core\AiMatch\AiMatchClient;
use App\Services\Core\AiOnboarding\AiOnboardingClient;
use App\Services\Core\AnonymousLink\AnonymousLinkClient;
use App\Services\Core\Chat\ChatClient;
use App\Services\Core\Discovery\DiscoveryClient;
use App\Services\Core\Likes\LikesClient;
use App\Services\Core\Profile\ProfileClient;
use App\Services\Core\Profile\ProfilePhotoClient;
use App\Services\Core\RandomMatch\RandomMatchClient;
use App\Services\Core\Referral\ReferralClient;
use App\Services\Core\Safety\SafetyClient;
use App\Services\Core\Settings\SettingsClient;
use App\Services\Core\Games\GamesClient;
use App\Services\Core\Games\TruthOrDareMatchClient;
use App\Services\Core\Support\SupportClient;
use App\Services\Core\Transport\CoreHttpClient;
use App\Services\Core\Transport\MemberRpcClient;
use App\Services\Core\Verification\VerificationClient;
use App\Services\Core\Plans\PlansClient;
use App\Services\Support\CacheSupportTicketStore;
use App\Services\Telegram\FakeTelegramProfilePhotoProvider;
use App\Services\Telegram\TelegramBotClient;
use App\Services\Telegram\TelegramProfilePhotoProvider;
use App\Services\Telegram\Transport\TelegramApiClient;
use App\Services\Webhook\CoreEventRouter;
use App\Services\Webhook\Handlers\DeliverAiMatchDailyReadyHandler;
use App\Services\Webhook\Handlers\DeliverOnboardingIncompleteReminderHandler;
use App\Services\Webhook\Handlers\DeliverAdminLoginOtpHandler;
use App\Services\Webhook\Handlers\DeliverAdminMessageHandler;
use App\Services\Webhook\Handlers\DeliverAnonymousMessageHandler;
use App\Services\Webhook\Handlers\DeliverChatMessageHandler;
use App\Services\Webhook\Handlers\DeliverChatRequestReceivedHandler;
use App\Services\Webhook\Handlers\DeliverChatRequestUpdatedHandler;
use App\Services\Webhook\Handlers\DeliverDiscoveryRefreshedHandler;
use App\Services\Webhook\Handlers\DeliverGameEndedHandler;
use App\Services\Webhook\Handlers\DeliverGameStartedHandler;
use App\Services\Webhook\Handlers\DeliverLikedYouHandler;
use App\Services\Webhook\Handlers\DeliverProfileViewedHandler;
use App\Services\Webhook\Handlers\DeliverLikesMatchedHandler;
use App\Services\Webhook\Handlers\DeliverMatchFoundHandler;
use App\Services\Webhook\Handlers\DeliverProfileRevealedHandler;
use App\Services\Webhook\Handlers\DeliverReferralMilestoneReachedHandler;
use App\Services\Webhook\Handlers\DeliverReferralQualifiedHandler;
use App\Services\Webhook\Handlers\DeliverSupportUserMessageHandler;
use App\Services\Webhook\Handlers\DeliverPaymentEventHandler;
use App\Services\Webhook\Handlers\DeliverTruthOrDareMatchFoundHandler;
use App\Services\Webhook\Handlers\DeliverWalletChangedHandler;
use App\Services\Webhook\WebhookLogger;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CoreHttpClientInterface::class, CoreHttpClient::class);
        $this->app->singleton(MemberRpcClientInterface::class, MemberRpcClient::class);
        $this->app->singleton(TelegramApiClientInterface::class, TelegramApiClient::class);
        $this->app->singleton(TelegramMessengerInterface::class, TelegramBotClient::class);

        $this->app->singleton(AccountClientInterface::class, AccountClient::class);
        $this->app->singleton(AdminStatsClientInterface::class, AdminStatsClient::class);
        $this->app->singleton(AiMatchClientInterface::class, AiMatchClient::class);
        $this->app->singleton(ProfileClientInterface::class, ProfileClient::class);
        $this->app->singleton(ProfilePhotoClientInterface::class, ProfilePhotoClient::class);
        $this->app->singleton(PlansClientInterface::class, PlansClient::class);
        $this->app->singleton(DiscoveryClientInterface::class, DiscoveryClient::class);
        $this->app->singleton(RandomMatchClientInterface::class, RandomMatchClient::class);
        $this->app->singleton(ChatClientInterface::class, ChatClient::class);
        $this->app->singleton(LikesClientInterface::class, LikesClient::class);
        $this->app->singleton(AnonymousLinkClientInterface::class, AnonymousLinkClient::class);
        $this->app->singleton(ReferralClientInterface::class, ReferralClient::class);
        $this->app->singleton(VerificationClientInterface::class, VerificationClient::class);
        $this->app->singleton(SafetyClientInterface::class, SafetyClient::class);
        $this->app->singleton(GamesClientInterface::class, GamesClient::class);
        $this->app->singleton(TruthOrDareMatchClientInterface::class, TruthOrDareMatchClient::class);
        $this->app->singleton(SupportClientInterface::class, SupportClient::class);
        $this->app->singleton(SettingsClientInterface::class, SettingsClient::class);
        $this->app->singleton(AiOnboardingClientInterface::class, AiOnboardingClient::class);

        // Not a singleton: re-evaluated on every resolution so tests/local dev can
        // flip `telegram.mock_profile_photo` at runtime without rebinding.
        $this->app->bind(TelegramProfilePhotoProviderInterface::class, function ($app) {
            return config('telegram.mock_profile_photo')
                ? new FakeTelegramProfilePhotoProvider
                : new TelegramProfilePhotoProvider($app->make(TelegramApiClientInterface::class));
        });

        $this->app->singleton(ConversationRepositoryInterface::class, ConversationRepository::class);

        $this->app->singleton(SupportTicketStoreInterface::class, function ($app) {
            return new CacheSupportTicketStore($app->make('cache')->store());
        });

        $this->app->singleton(ChatReplyPendingStoreInterface::class, function ($app) {
            return new CacheChatReplyPendingStore($app->make('cache')->store());
        });

        $this->app->tag([
            DeliverChatMessageHandler::class,
            DeliverMatchFoundHandler::class,
            DeliverChatRequestReceivedHandler::class,
            DeliverChatRequestUpdatedHandler::class,
            DeliverAnonymousMessageHandler::class,
            DeliverWalletChangedHandler::class,
            DeliverProfileRevealedHandler::class,
            DeliverReferralQualifiedHandler::class,
            DeliverReferralMilestoneReachedHandler::class,
            DeliverDiscoveryRefreshedHandler::class,
            DeliverAiMatchDailyReadyHandler::class,
            DeliverOnboardingIncompleteReminderHandler::class,
            DeliverGameStartedHandler::class,
            DeliverGameEndedHandler::class,
            DeliverTruthOrDareMatchFoundHandler::class,
            DeliverSupportUserMessageHandler::class,
            DeliverPaymentEventHandler::class,
            DeliverLikedYouHandler::class,
            DeliverLikesMatchedHandler::class,
            DeliverProfileViewedHandler::class,
            DeliverAdminMessageHandler::class,
            DeliverAdminLoginOtpHandler::class,
        ], 'webhook.member_event_handlers');

        $this->app->singleton(CoreEventRouter::class, function ($app) {
            return new CoreEventRouter(
                $app->tagged('webhook.member_event_handlers'),
                $app->make(WebhookLogger::class),
            );
        });
    }

    public function boot(): void
    {
        $trustedProxies = config('app.trusted_proxies');
        if (is_string($trustedProxies) && $trustedProxies !== '') {
            TrustProxies::at(
                str_contains($trustedProxies, ',')
                    ? array_map(trim(...), explode(',', $trustedProxies))
                    : $trustedProxies,
            );
        }

        if (config('app.force_https')) {
            URL::forceHttps();
        }
    }
}
