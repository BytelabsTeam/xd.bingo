<?php

namespace Tests\Unit;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Core\AiOnboardingClientInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramDownloadedFile;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\BotProduct\BotMemberApi;
use App\Services\BotProduct\BotOnboardingFlow;
use App\Services\BotProduct\BotProductMessages;
use App\Services\BotProduct\BotProfilePhotoSender;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramFileDownloader;
use App\Services\Telegram\TelegramKeyboardBuilder;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class BotOnboardingFlowTest extends TestCase
{
    private FakeTelegramMessenger $telegram;

    private BotMemberApi $api;

    private AiOnboardingClientInterface $photos;

    private ConversationRepositoryInterface $conversations;

    private TelegramFileDownloader $files;

    private BotProfilePhotoSender $photoSender;

    private BotMenuBuilder $menuBuilder;

    private BotOnboardingFlow $flow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->telegram = new FakeTelegramMessenger;
        $this->api = Mockery::mock(BotMemberApi::class);
        $this->photos = Mockery::mock(AiOnboardingClientInterface::class);
        $this->conversations = Mockery::mock(ConversationRepositoryInterface::class);
        $this->conversations->shouldReceive('updateState')
            ->byDefault()
            ->andReturnUsing(function (
                TelegramConversation $conversation,
                ConversationState $state,
                ?ConversationContext $context = null,
            ): TelegramConversation {
                $conversation->state = $state->value;
                if ($context !== null) {
                    $conversation->context = $context->toArray();
                }

                return $conversation;
            });
        $this->files = Mockery::mock(TelegramFileDownloader::class);
        $this->photoSender = Mockery::mock(BotProfilePhotoSender::class);
        $this->menuBuilder = new BotMenuBuilder(
            new TelegramKeyboardBuilder,
            new MiniAppUrlBuilder,
        );

        $this->flow = new BotOnboardingFlow(
            $this->api,
            $this->photos,
            $this->conversations,
            $this->telegram,
            new TelegramKeyboardBuilder,
            $this->menuBuilder,
            $this->files,
            $this->photoSender,
        );
    }

    #[Test]
    public function begin_asks_for_display_name_when_no_session(): void
    {
        $conversation = $this->conversation();

        $this->api->shouldReceive('aiOnboardingStatus')
            ->once()
            ->with('u1')
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'None',
                'session_id' => null,
                'conversation_phase' => null,
                'missing_requirements' => ['display_name', 'gender', 'birth_date'],
                'messages' => [],
            ]);

        $this->api->shouldReceive('getProfile')
            ->once()
            ->andReturn(['display_name' => '', 'gender' => '', 'birth_date' => '']);

        $this->flow->begin($conversation, 'u1');

        $this->assertSame(BotProductMessages::onboardingAskGreeting(), $this->telegram->sent[0]['text'] ?? null);
        $this->assertSame(BotProductMessages::onboardingAskName(), $this->telegram->sent[1]['text'] ?? null);
        $this->assertSame('name', $conversation->context['ob_step'] ?? null);
    }

    #[Test]
    public function start_callback_enters_wizard(): void
    {
        $conversation = $this->conversation(ConversationState::MainMenu);

        $this->api->shouldReceive('aiOnboardingStatus')->once()->andReturn([
            'onboarding_completed' => false,
            'status' => 'None',
            'session_id' => null,
            'missing_requirements' => ['display_name'],
            'messages' => [],
        ]);
        $this->api->shouldReceive('getProfile')->once()->andReturn([]);

        $update = $this->callbackUpdate('bp:ob:start');
        $this->assertTrue($this->flow->handles($update, $conversation));
        $this->assertTrue($this->flow->handle($conversation, $update));
        $this->assertSame(BotProductMessages::onboardingAskGreeting(), $this->telegram->sent[0]['text'] ?? null);
        $this->assertSame(BotProductMessages::onboardingAskName(), $this->telegram->sent[1]['text'] ?? null);
    }

    #[Test]
    public function name_reply_asks_gender_without_thinking_text(): void
    {
        $conversation = $this->conversation(
            ConversationState::OnboardingWizard,
            ['bot_onboarding' => true, 'ob_step' => 'name'],
        );

        $update = $this->textUpdate('Hassan');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertSame([BotProductMessages::onboardingAskGender()], $texts);
        $this->assertSame([], $this->telegram->actions);
        $this->assertSame('gender', $conversation->context['ob_step'] ?? null);
        $this->assertSame('Hassan', $conversation->context['ob_name'] ?? null);
    }

    #[Test]
    public function base_data_flow_puts_profile_starts_session_and_renders_quick_replies(): void
    {
        $conversation = $this->conversation(
            ConversationState::OnboardingWizard,
            ['bot_onboarding' => true, 'ob_step' => 'birth', 'ob_name' => 'حسن', 'ob_gender' => 'Male'],
        );

        $this->api->shouldReceive('updateProfile')
            ->once()
            ->with('u1', Mockery::on(function (array $payload): bool {
                return ($payload['display_name'] ?? null) === 'حسن'
                    && ($payload['gender'] ?? null) === 'Male'
                    && isset($payload['birth_date']);
            }))
            ->andReturn([]);

        $statusAfterStart = [
            'onboarding_completed' => false,
            'status' => 'InProgress',
            'session_id' => 9,
            'conversation_phase' => 'location_confirm',
            'awaiting_location_confirmation' => true,
            'photo_step_active' => true,
            'quick_replies' => ['yes', 'no'],
            'pending_replies' => ['تهران درسته؟'],
            'missing_requirements' => ['city_id'],
            'messages' => [['role' => 'assistant', 'content' => 'تهران درسته؟']],
        ];

        $this->api->shouldReceive('aiOnboardingStart')->once()->andReturn($statusAfterStart);

        $update = $this->textUpdate('۱۳۷۵/۰۵/۱۲');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertNotContains(BotProductMessages::onboardingThinking(), $texts);
        $this->assertNotContains(BotProductMessages::onboardingAskPhoto(), $texts);
        $this->assertNotContains('👇', $texts);
        $this->assertContains('تهران درسته؟', $texts);
        $this->assertContains('typing', array_column($this->telegram->actions, 'action'));

        $withMarkup = null;
        foreach ($this->telegram->sent as $msg) {
            if (isset($msg['params']['reply_markup'])) {
                $withMarkup = $msg;
            }
        }
        $this->assertNotNull($withMarkup);
        $this->assertSame('تهران درسته؟', $withMarkup['text'] ?? null);
        $encoded = json_encode($withMarkup['params']['reply_markup'] ?? []);
        $this->assertIsString($encoded);
        $this->assertStringContainsString('bp:ob:qr:yes', $encoded);
        $this->assertStringContainsString('bp:ob:qr:no', $encoded);
        $this->assertTrue($conversation->context['ob_base_done'] ?? false);
    }

    #[Test]
    public function location_text_goes_to_core_after_base_data_done(): void
    {
        $conversation = $this->conversation(
            ConversationState::OnboardingWizard,
            ['bot_onboarding' => true, 'ob_base_done' => true],
        );

        $this->api->shouldReceive('aiOnboardingMessage')
            ->once()
            ->with('u1', ['message' => 'تهران'])
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'location_confirm',
                'quick_replies' => ['yes', 'no'],
                'pending_replies' => ['تهران درسته؟'],
                'missing_requirements' => ['city_id'],
                'messages' => [['role' => 'assistant', 'content' => 'تهران درسته؟']],
            ]);

        $update = $this->textUpdate('تهران');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertContains('تهران درسته؟', $texts);
        $this->assertNotContains(BotProductMessages::onboardingAskGender(), $texts);
        $this->assertNotContains(BotProductMessages::onboardingAskBirth(), $texts);
    }

    #[Test]
    public function compound_soft_tag_prompt_stays_one_message_like_miniapp(): void
    {
        $conversation = $this->conversation(
            ConversationState::OnboardingWizard,
            ['bot_onboarding' => true, 'ob_base_done' => true],
        );

        $compound = 'معمولاً روزات چطور می‌گذره و آخر هفته‌ها بیشتر چیکار می‌کنی؟ '
            .'خودت رو بیشتر آدم آروم و تنهایی‌دوست می‌دونی یا اجتماعی و پرانرژی؟ '
            .'و توی رابطه چی برات خط قرمزه که اصلاً کنار نمیای؟';

        $this->api->shouldReceive('aiOnboardingMessage')
            ->once()
            ->with('u1', ['message' => 'من اهل کوهنوردی‌ام'])
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'self_tags_life_values',
                'pending_replies' => [$compound],
                'missing_requirements' => ['self_tags'],
                'messages' => [['role' => 'assistant', 'content' => $compound]],
                'quick_replies' => [],
            ]);

        $update = $this->textUpdate('من اهل کوهنوردی‌ام');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_values(array_filter(
            array_column($this->telegram->sent, 'text'),
            static fn (string $t): bool => $t !== '',
        ));

        $this->assertSame([$compound], $texts);
    }

    #[Test]
    public function looking_for_callback_posts_looking_for_payload(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);

        $this->api->shouldReceive('aiOnboardingMessage')
            ->once()
            ->with('u1', ['looking_for' => 'Friendship'])
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'self_tags_life_values',
                'pending_replies' => ['درباره خودت بگو'],
                'missing_requirements' => ['self_tags'],
                'messages' => [['role' => 'assistant', 'content' => 'درباره خودت بگو']],
                'quick_replies' => [],
            ]);

        $update = $this->callbackUpdate('bp:ob:lf:Friendship');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertContains('درباره خودت بگو', $texts);
    }

    #[Test]
    public function appearance_toggle_edits_same_keyboard_without_new_choose_message(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard, [
            'bot_onboarding' => true,
            'ob_appearance_ids' => [],
            'ob_appearance_msg_id' => 55,
            'ob_appearance_snapshot' => [
                'min_selections' => 1,
                'max_selections' => 1,
                'options' => [
                    ['own_tag_id' => 10, 'label' => 'بلند'],
                    ['own_tag_id' => 11, 'label' => 'کوتاه'],
                ],
            ],
        ]);

        $before = count($this->telegram->sent);
        $update = $this->callbackUpdate('bp:ob:ap:t:10', messageId: 55);
        $this->assertTrue($this->flow->handle($conversation, $update));

        $this->assertCount($before, $this->telegram->sent);
        $this->assertCount(1, $this->telegram->editedMarkups);
        $this->assertSame(55, $this->telegram->editedMarkups[0]['message_id']);
        $this->assertSame([10], $conversation->context['ob_appearance_ids'] ?? null);

        $firstButton = $this->telegram->editedMarkups[0]['reply_markup']['inline_keyboard'][0][0]['text'] ?? null;
        $this->assertSame('✓ بلند', $firstButton);
    }

    #[Test]
    public function quick_reply_sends_farsi_label(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);

        $this->api->shouldReceive('aiOnboardingMessage')
            ->once()
            ->with('u1', ['message' => 'درسته'])
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'looking_for',
                'looking_for_options' => [
                    'min_selections' => 1,
                    'max_selections' => 1,
                    'options' => [
                        ['id' => 'Friendship', 'label' => 'دوستی'],
                    ],
                ],
                'pending_replies' => ['دنبال چی هستی؟'],
                'missing_requirements' => ['looking_for'],
                'messages' => [['role' => 'assistant', 'content' => 'دنبال چی هستی؟']],
            ]);

        $update = $this->callbackUpdate('bp:ob:qr:yes');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $last = end($this->telegram->sent);
        $encoded = json_encode($last['params']['reply_markup'] ?? []);
        $this->assertIsString($encoded);
        $this->assertStringContainsString('bp:ob:lf:sel:Friendship', $encoded);
        $this->assertStringContainsString('bp:ob:lf:ok', $encoded);
    }

    #[Test]
    public function photo_without_face_is_stored_without_hard_reject(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);

        $this->files->shouldReceive('download')
            ->once()
            ->andReturn(new TelegramDownloadedFile('bytes', 'image/jpeg', 'onboarding.jpg'));

        $this->photos->shouldReceive('uploadPhotos')
            ->once()
            ->andReturn([
                'photos' => [[
                    'id' => 4,
                    'is_primary' => false,
                    'face_detected' => false,
                ]],
                'rejected' => [],
                'status' => [
                    'onboarding_completed' => false,
                    'status' => 'InProgress',
                    'session_id' => 1,
                    'conversation_phase' => 'self_tags_block_1',
                    'photo_step_active' => false,
                    'photo_skippable' => false,
                    'pending_replies' => ['خودت رو توصیف کن'],
                    'missing_requirements' => [],
                    'photos' => [[
                        'id' => 4,
                        'is_primary' => false,
                        'face_detected' => false,
                    ]],
                    'messages' => [],
                ],
            ]);

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'message',
            externalUserId: 'u1',
            text: null,
            callbackQueryId: null,
            callbackData: null,
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: null,
            chat: null,
            photoFileId: 'file-1',
        );

        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertNotContains(BotProductMessages::onboardingPhotoRejected(), $texts);
        $this->assertContains('خودت رو توصیف کن', $texts);
    }

    #[Test]
    public function photo_accept_polls_until_match_preview_and_shows_candidate(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);

        $this->files->shouldReceive('download')
            ->once()
            ->andReturn(new TelegramDownloadedFile('bytes', 'image/jpeg', 'onboarding.jpg'));

        $this->photos->shouldReceive('uploadPhotos')
            ->once()
            ->andReturn([
                'photos' => [[
                    'id' => 9,
                    'is_primary' => true,
                    'analysis_pending' => true,
                ]],
                'rejected' => [],
                'status' => [
                    'onboarding_completed' => false,
                    'status' => 'InProgress',
                    'session_id' => 1,
                    'conversation_phase' => 'photo',
                    'photo_step_active' => true,
                    'pending_replies' => ['عالیه! عکست رو گرفتم 📸✨  پروفایلت داره کامل‌تر میشه.'],
                    'missing_requirements' => [],
                    'photos' => [[
                        'id' => 9,
                        'is_primary' => true,
                        'analysis_pending' => true,
                    ]],
                    'messages' => [],
                ],
            ]);

        $this->api->shouldReceive('aiOnboardingStatus')
            ->once()
            ->with('u1')
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'match_preview',
                'pending_replies' => ['چند تا نمونه برات پیدا کردم:'],
                'missing_requirements' => [],
                'photos' => [[
                    'id' => 9,
                    'is_primary' => true,
                    'analysis_pending' => false,
                ]],
                'match_preview' => [
                    'candidates' => [[
                        'id' => 42,
                        'display_name' => 'سارا',
                        'primary_photo_url' => 'https://cdn.example.com/sara.jpg',
                    ]],
                    'feedback' => ['entries' => []],
                ],
                'messages' => [],
            ]);

        $this->photoSender->shouldReceive('send')
            ->once()
            ->withArgs(function ($chatId, $user, $params) {
                $caption = (string) ($params['caption'] ?? '');

                return $chatId === 'u1'
                    && $caption === 'سارا'
                    && ! str_contains($caption, '%')
                    && ! str_contains($caption, '⭐');
            })
            ->andReturn(99);

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'message',
            externalUserId: 'u1',
            text: null,
            callbackQueryId: null,
            callbackData: null,
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: null,
            chat: null,
            photoFileId: 'file-1',
        );

        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertContains('عالیه! عکست رو گرفتم 📸✨  پروفایلت داره کامل‌تر میشه.', $texts);
        $this->assertContains('چند تا نمونه برات پیدا کردم:', $texts);
    }

    #[Test]
    public function photo_ask_copy_strips_trailing_question_mark(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);

        $this->api->shouldReceive('aiOnboardingStatus')
            ->once()
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'photo',
                'photo_step_active' => true,
                'photo_skippable' => false,
                'pending_replies' => ['یه عکس از خودت بفرست؟'],
                'missing_requirements' => ['profile_photo'],
                'messages' => [],
            ]);

        $this->flow->begin($conversation, 'u1');

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertContains('یه عکس از خودت بفرست.', $texts);
        $this->assertNotContains('یه عکس از خودت بفرست؟', $texts);

        $encoded = json_encode(array_column($this->telegram->sent, 'params'));
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('ph:skip', $encoded);
    }

    #[Test]
    public function photo_skip_callback_maps_not_skippable_error(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard, [
            'bot_onboarding' => true,
        ]);

        $this->api->shouldReceive('aiOnboardingSkipPhoto')
            ->once()
            ->with('u1')
            ->andThrow(new \App\Exceptions\BusinessRuleException(
                'Photo not skippable',
                'onboarding.photo_not_skippable',
            ));

        $update = $this->callbackUpdate('bp:ob:ph:skip');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $this->assertSame(
            BotProductMessages::onboardingPhotoNotSkippable(),
            $this->telegram->sent[0]['text'] ?? null,
        );
    }

    #[Test]
    public function completed_onboarding_without_primary_face_sends_nudge(): void
    {
        $conversation = $this->conversation();

        $this->api->shouldReceive('aiOnboardingStatus')
            ->once()
            ->andReturn([
                'onboarding_completed' => true,
                'status' => 'Completed',
                'session_id' => 1,
                'primary_face_ready' => false,
                'photos' => [
                    ['id' => 4, 'is_primary' => false, 'face_detected' => false],
                ],
                'missing_requirements' => [],
                'messages' => [],
            ]);

        $this->flow->begin($conversation, 'u1');

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertContains(BotProductMessages::onboardingCompleted(), $texts);
        $this->assertContains(BotProductMessages::primaryFaceNudge(), $texts);
    }

    #[Test]
    public function photo_accept_nudges_core_when_stuck_after_ack(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);

        $this->files->shouldReceive('download')
            ->once()
            ->andReturn(new TelegramDownloadedFile('bytes', 'image/jpeg', 'onboarding.jpg'));

        $stuckPhoto = [
            'onboarding_completed' => false,
            'status' => 'InProgress',
            'session_id' => 1,
            'conversation_phase' => 'photo',
            'photo_step_active' => true,
            'pending_replies' => ['عالیه! عکست رو گرفتم 📸✨  پروفایلت داره کامل‌تر میشه.'],
            'missing_requirements' => [],
            'photos' => [[
                'id' => 9,
                'is_primary' => true,
                'analysis_pending' => false,
            ]],
            'messages' => [],
        ];

        $this->photos->shouldReceive('uploadPhotos')
            ->once()
            ->andReturn([
                'photos' => $stuckPhoto['photos'],
                'rejected' => [],
                'status' => $stuckPhoto,
            ]);

        // pollWhileWaiting (budget) + ensureNextStepAfterPhoto recovery GET
        $this->api->shouldReceive('aiOnboardingStatus')
            ->times(13)
            ->with('u1')
            ->andReturn($stuckPhoto);

        $this->api->shouldReceive('aiOnboardingMessage')
            ->once()
            ->with('u1', ['message' => BotProductMessages::onboardingContinue()])
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'match_preview',
                'pending_replies' => ['حدود چند نفر نزدیکت ممکنه برات مناسب باشن؟'],
                'missing_requirements' => [],
                'photos' => $stuckPhoto['photos'],
                'match_preview' => [
                    'estimate' => 400,
                    'candidates' => [[
                        'id' => 7,
                        'display_name' => 'مینا',
                        'primary_photo_url' => 'https://cdn.example.com/mina.jpg',
                    ]],
                    'feedback' => ['entries' => []],
                ],
                'messages' => [],
            ]);

        $this->photoSender->shouldReceive('send')
            ->once()
            ->withArgs(function ($chatId, $user, $params) {
                $caption = (string) ($params['caption'] ?? '');

                return $chatId === 'u1'
                    && $caption === 'مینا'
                    && ! str_contains($caption, '%')
                    && ! str_contains($caption, '⭐');
            })
            ->andReturn(55);

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'message',
            externalUserId: 'u1',
            text: null,
            callbackQueryId: null,
            callbackData: null,
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: null,
            chat: null,
            photoFileId: 'file-1',
        );

        $this->assertTrue($this->flow->handle($conversation, $update));

        $texts = array_column($this->telegram->sent, 'text');
        $this->assertContains('عالیه! عکست رو گرفتم 📸✨  پروفایلت داره کامل‌تر میشه.', $texts);
        $this->assertContains('حدود چند نفر نزدیکت ممکنه برات مناسب باشن؟', $texts);
    }

    #[Test]
    public function match_feedback_then_complete_opens_mini_app(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);

        $this->api->shouldReceive('aiOnboardingMatchFeedback')
            ->once()
            ->with('u1', ['candidate_id' => 42, 'liked' => true])
            ->andReturn([
                'onboarding_completed' => false,
                'status' => 'InProgress',
                'session_id' => 1,
                'conversation_phase' => 'confirm',
                'pending_replies' => [],
                'missing_requirements' => [],
                'messages' => [['role' => 'assistant', 'content' => 'تمام']],
                'match_preview' => [
                    'candidates' => [],
                    'feedback' => ['completed' => true],
                ],
            ]);

        $this->api->shouldReceive('aiOnboardingComplete')
            ->once()
            ->andReturn([
                'onboarding_completed' => true,
                'completed' => true,
                'status' => 'Completed',
                'primary_face_ready' => true,
                'messages' => [['role' => 'assistant', 'content' => 'تمام']],
                'missing_requirements' => [],
            ]);

        $update = $this->callbackUpdate('bp:ob:mf:42:1');
        $this->assertTrue($this->flow->handle($conversation, $update));

        $this->assertSame(ConversationState::MainMenu->value, $conversation->state);
        $last = end($this->telegram->sent);
        $this->assertSame(BotProductMessages::onboardingCompleted(), $last['text'] ?? null);
        $this->assertArrayHasKey('web_app', $last['params']['reply_markup']['inline_keyboard'][0][0] ?? []);
    }

    #[Test]
    public function handles_returns_true_for_onboarding_wizard_state(): void
    {
        $conversation = $this->conversation(ConversationState::OnboardingWizard);
        $update = $this->textUpdate('سلام');

        $this->assertTrue($this->flow->handles($update, $conversation));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function conversation(
        ConversationState $state = ConversationState::MainMenu,
        array $context = [],
    ): TelegramConversation {
        $conversation = new TelegramConversation;
        $conversation->external_user_id = 'u1';
        $conversation->state = $state->value;
        $conversation->context = $context;

        return $conversation;
    }

    private function callbackUpdate(string $data, ?int $messageId = 1): TelegramUpdateData
    {
        return new TelegramUpdateData(
            updateId: 1,
            type: 'callback_query',
            externalUserId: 'u1',
            text: null,
            callbackQueryId: 'cq1',
            callbackData: $data,
            messageId: $messageId,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: null,
            chat: null,
        );
    }

    private function textUpdate(string $text): TelegramUpdateData
    {
        return new TelegramUpdateData(
            updateId: 1,
            type: 'message',
            externalUserId: 'u1',
            text: $text,
            callbackQueryId: null,
            callbackData: null,
            messageId: 1,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: null,
            chat: null,
        );
    }
}
