<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Core\ProfilePhotoClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Exceptions\BusinessRuleException;
use App\Models\TelegramConversation;
use App\Services\MiniApp\Location\LocationService;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\TelegramFileDownloader;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Support\DisplayNameValidator;
use App\Support\JalaliCalendar;
use App\Support\PrimaryFacePolicy;
use Illuminate\Support\Facades\Log;

class BotProfileFlow
{
    public const CALLBACK_PREFIX = 'bp:prof:';

    private const CITY_PAGE_SIZE = 8;

    public function __construct(
        private readonly BotMemberApi $api,
        private readonly MemberResponseMapper $mapper,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly BotMenuBuilder $menuBuilder,
        private readonly BotProfilePhotoSender $photos,
        private readonly LocationService $locations,
        private readonly ProfilePhotoClientInterface $profilePhotos,
        private readonly TelegramFileDownloader $files,
    ) {}

    public function show(TelegramConversation $conversation, string $externalUserId): void
    {
        try {
            $raw = $this->api->getProfile($externalUserId);
            $profile = is_array($raw['profile'] ?? null) ? $raw['profile'] : $raw;
            if (! is_array($profile) || $profile === []) {
                $profile = is_array($raw['data'] ?? null) ? $raw['data'] : $raw;
            }
            if (is_array($profile['profile'] ?? null)) {
                $profile = $profile['profile'];
            }
            $mapped = $this->mapper->mapOwnProfile(is_array($profile) ? $profile : []);
            try {
                $plansMe = $this->api->plansMe($externalUserId);
                $planName = (string) ($plansMe['subscription']['plan']['name']
                    ?? $plansMe['subscription']['plan']['code']
                    ?? 'Free');
            } catch (\Throwable) {
                $planName = 'Free';
            }
        } catch (\Throwable $e) {
            Log::warning('bot_product_profile_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::profileFailed(),
                $this->menuBuilder->buildPreviewMainMenu(),
            );

            return;
        }

        $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext(['bot_product' => true]),
        );

        $this->telegram->sendMessage(
            $externalUserId,
            '👤 پروفایل',
            $this->menuBuilder->buildRemoveReplyKeyboard(),
        );

        $body = $this->buildProfileBody($mapped, $planName);
        $replyMarkup = $this->editKeyboard();

        if (mb_strlen($body) <= 1024) {
            $photoSent = $this->photos->send($externalUserId, $mapped, [
                'caption' => $body,
                'parse_mode' => 'HTML',
                'reply_markup' => $replyMarkup,
            ]);

            if ($photoSent !== null) {
                return;
            }
        } else {
            $short = '👤 <b>پروفایل تو</b>';
            $this->photos->send($externalUserId, $mapped, [
                'caption' => $short,
                'parse_mode' => 'HTML',
            ]);
        }

        $this->telegram->sendMessage(
            $externalUserId,
            $body,
            [
                'parse_mode' => 'HTML',
                'reply_markup' => $replyMarkup,
            ],
        );
    }

    public function handleCallback(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $data = (string) $update->callbackData;

        if (! str_starts_with($data, self::CALLBACK_PREFIX)) {
            return false;
        }

        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }

        $rest = substr($data, strlen(self::CALLBACK_PREFIX));
        $externalUserId = $update->externalUserId;

        if ($rest === 'name') {
            return $this->beginTextEdit($conversation, $externalUserId, 'name', BotProductMessages::askDisplayName());
        }
        if ($rest === 'bio') {
            return $this->beginTextEdit($conversation, $externalUserId, 'bio', BotProductMessages::askBio());
        }
        if ($rest === 'self') {
            return $this->beginTextEdit($conversation, $externalUserId, 'self', BotProductMessages::askSelfText());
        }
        if ($rest === 'desired') {
            return $this->beginTextEdit($conversation, $externalUserId, 'desired', BotProductMessages::askDesiredText());
        }
        if ($rest === 'height') {
            return $this->beginTextEdit($conversation, $externalUserId, 'height', BotProductMessages::askHeight());
        }
        if ($rest === 'birth') {
            return $this->beginTextEdit($conversation, $externalUserId, 'birth', BotProductMessages::askBirthDate());
        }
        if ($rest === 'photo') {
            return $this->beginTextEdit($conversation, $externalUserId, 'photo', BotProductMessages::askPrimaryPhoto());
        }
        if ($rest === 'gender') {
            $this->conversations->updateState(
                $conversation,
                ConversationState::ProfileWizard,
                new ConversationContext(['bot_product' => true, 'profile_edit' => 'gender']),
            );
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::askGender(),
                [
                    'reply_markup' => $this->keyboard->inlineKeyboard([
                        [
                            ['text' => '👨 مرد', 'callback_data' => self::CALLBACK_PREFIX.'g:Male'],
                            ['text' => '👩 زن', 'callback_data' => self::CALLBACK_PREFIX.'g:Female'],
                        ],
                        [
                            ['text' => '🏠 منوی اصلی', 'callback_data' => 'bp:home'],
                        ],
                    ]),
                ],
            );

            return true;
        }
        if (str_starts_with($rest, 'g:')) {
            $gender = substr($rest, 2);
            if (! in_array($gender, ['Male', 'Female'], true)) {
                return true;
            }

            return $this->saveAndRefresh($conversation, $externalUserId, ['gender' => $gender]);
        }
        if ($rest === 'loc') {
            return $this->showProvincePicker($conversation, $externalUserId);
        }
        if (str_starts_with($rest, 'prov:')) {
            $provinceId = (int) substr($rest, 5);
            if ($provinceId <= 0) {
                return true;
            }

            return $this->showCityPicker($conversation, $externalUserId, $provinceId, page: 0);
        }
        if (str_starts_with($rest, 'citypage:')) {
            $parts = explode(':', substr($rest, strlen('citypage:')), 2);
            $provinceId = (int) ($parts[0] ?? 0);
            $page = (int) ($parts[1] ?? 0);
            if ($provinceId <= 0) {
                return true;
            }

            return $this->showCityPicker($conversation, $externalUserId, $provinceId, $page);
        }
        if (str_starts_with($rest, 'city:')) {
            $cityId = (int) substr($rest, 5);
            $provinceId = (int) $conversation->contextDto()->get('profile_edit_province_id', 0);
            if ($cityId <= 0 || $provinceId <= 0) {
                $this->telegram->sendMessage($externalUserId, BotProductMessages::profileUpdateFailed());

                return true;
            }

            return $this->saveAndRefresh($conversation, $externalUserId, [
                'province_id' => $provinceId,
                'city_id' => $cityId,
            ]);
        }

        return true;
    }

    public function handleWizardMessage(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        if ($conversation->stateEnum() !== ConversationState::ProfileWizard) {
            return false;
        }

        $step = (string) $conversation->contextDto()->get('profile_edit', '');
        if ($step === '') {
            return false;
        }

        if ($step === 'photo') {
            return $this->handlePhotoUpload($conversation, $update);
        }

        if ($step === 'gender' || $step === 'loc') {
            return false;
        }

        $text = trim((string) ($update->text ?? ''));
        if ($text === '' || BotMenuLabels::isKnownButton($text) || str_starts_with($text, '/')) {
            return false;
        }

        $text = $this->normalizeDigits($text);

        try {
            $payload = $this->payloadFromTextStep($step, $text);
            if ($payload === null) {
                return true;
            }
            $this->api->updateProfile($update->externalUserId, $payload);
        } catch (\InvalidArgumentException $e) {
            $this->telegram->sendMessage($update->externalUserId, $e->getMessage());

            return true;
        } catch (\Throwable $e) {
            Log::warning('bot_product_profile_update_failed', [
                'external_user_id' => $update->externalUserId,
                'step' => $step,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $update->externalUserId,
                BotProductMessages::profileUpdateFailed(),
            );

            return true;
        }

        return $this->finishEdit($conversation, $update->externalUserId);
    }

    /**
     * @param  array<string, mixed>  $mapped
     */
    private function buildProfileBody(array $mapped, string $planName): string
    {
        $name = (string) ($mapped['display_name'] ?? '—');
        $verified = ! empty($mapped['is_verified']);
        $gender = (string) ($mapped['gender_label'] ?? $mapped['gender'] ?? '—');
        $age = isset($mapped['age']) && $mapped['age'] !== null && $mapped['age'] !== ''
            ? (string) $mapped['age']
            : '—';
        $height = isset($mapped['height']) && is_numeric($mapped['height'])
            ? (int) $mapped['height']
            : null;
        $bio = trim((string) ($mapped['bio'] ?? ''));
        $selfText = trim((string) ($mapped['self_text'] ?? ''));
        $desiredText = trim((string) ($mapped['desired_text'] ?? ''));
        $city = $this->locationLabel($mapped['city'] ?? null);
        $province = $this->locationLabel($mapped['province'] ?? null);
        $location = trim($city.($city !== '' && $province !== '' ? '، ' : '').$province);
        $tags = [];
        foreach ($mapped['tags'] ?? [] as $tag) {
            if (! is_array($tag)) {
                continue;
            }
            $tagName = trim((string) ($tag['name'] ?? ''));
            if ($tagName !== '') {
                $tags[] = $tagName;
            }
        }

        $title = '👤 <b>پروفایل تو</b>';
        if ($verified) {
            $title .= ' ✓';
        }

        $lines = [
            $title,
            'نام: <b>'.$this->escape($name).'</b>',
            'جنسیت: '.$this->escape($gender),
            'سن: '.$this->escape($age),
        ];

        if ($height !== null && $height >= 100) {
            $lines[] = 'قد: '.$height.' سانتی‌متر';
        }

        $lines[] = 'پلن: <b>'.$this->escape($planName).'</b>';

        if ($location !== '') {
            $lines[] = 'موقعیت: '.$this->escape($location);
        }

        if ($bio !== '') {
            $lines[] = '';
            $lines[] = $this->escape(mb_substr($bio, 0, 400));
        }
        if ($selfText !== '') {
            $lines[] = '';
            $lines[] = '💬 '.$this->escape(mb_substr($selfText, 0, 250));
        }
        if ($desiredText !== '') {
            $lines[] = '🔎 '.$this->escape(mb_substr($desiredText, 0, 250));
        }
        if ($tags !== []) {
            $lines[] = '';
            $lines[] = '🏷 '.$this->escape(mb_substr(implode(' · ', $tags), 0, 250));
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    private function editKeyboard(): array
    {
        return $this->keyboard->inlineKeyboard([
            [
                ['text' => '✏️ نام', 'callback_data' => self::CALLBACK_PREFIX.'name'],
                ['text' => '📝 بیو', 'callback_data' => self::CALLBACK_PREFIX.'bio'],
            ],
            [
                ['text' => '⚧ جنسیت', 'callback_data' => self::CALLBACK_PREFIX.'gender'],
                ['text' => '🎂 تولد', 'callback_data' => self::CALLBACK_PREFIX.'birth'],
            ],
            [
                ['text' => '📏 قد', 'callback_data' => self::CALLBACK_PREFIX.'height'],
                ['text' => '📍 موقعیت', 'callback_data' => self::CALLBACK_PREFIX.'loc'],
            ],
            [
                ['text' => '💬 درباره من', 'callback_data' => self::CALLBACK_PREFIX.'self'],
                ['text' => '🔎 دنبال چی', 'callback_data' => self::CALLBACK_PREFIX.'desired'],
            ],
            [
                ['text' => '🖼 عکس اصلی', 'callback_data' => self::CALLBACK_PREFIX.'photo'],
            ],
            [
                ['text' => '🏠 منوی اصلی', 'callback_data' => 'bp:home'],
            ],
        ]);
    }

    private function beginTextEdit(
        TelegramConversation $conversation,
        string $externalUserId,
        string $step,
        string $prompt,
    ): bool {
        $this->conversations->updateState(
            $conversation,
            ConversationState::ProfileWizard,
            new ConversationContext([
                'bot_product' => true,
                'profile_edit' => $step,
            ]),
        );
        $this->telegram->sendMessage(
            $externalUserId,
            $prompt,
            $this->menuBuilder->buildPreviewMainMenu(),
        );

        return true;
    }

    private function showProvincePicker(TelegramConversation $conversation, string $externalUserId): bool
    {
        try {
            $payload = $this->locations->provinces();
            $provinces = is_array($payload['provinces'] ?? null) ? $payload['provinces'] : [];
        } catch (\Throwable $e) {
            Log::warning('bot_product_profile_provinces_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::profileUpdateFailed());

            return true;
        }

        $this->conversations->updateState(
            $conversation,
            ConversationState::ProfileWizard,
            new ConversationContext(['bot_product' => true, 'profile_edit' => 'loc']),
        );

        $rows = [];
        $row = [];
        foreach ($provinces as $province) {
            if (! is_array($province)) {
                continue;
            }
            $id = (int) ($province['id'] ?? 0);
            $name = trim((string) ($province['name_fa'] ?? $province['name'] ?? ''));
            if ($id <= 0 || $name === '') {
                continue;
            }
            $row[] = ['text' => $name, 'callback_data' => self::CALLBACK_PREFIX.'prov:'.$id];
            if (count($row) === 2) {
                $rows[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $rows[] = $row;
        }
        $rows[] = [['text' => '🏠 منوی اصلی', 'callback_data' => 'bp:home']];

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::askProvince(),
            ['reply_markup' => $this->keyboard->inlineKeyboard($rows)],
        );

        return true;
    }

    private function showCityPicker(
        TelegramConversation $conversation,
        string $externalUserId,
        int $provinceId,
        int $page,
    ): bool {
        try {
            $payload = $this->locations->cities($provinceId);
            $cities = is_array($payload['cities'] ?? null) ? $payload['cities'] : [];
        } catch (\Throwable $e) {
            Log::warning('bot_product_profile_cities_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::profileUpdateFailed());

            return true;
        }

        $valid = [];
        foreach ($cities as $city) {
            if (! is_array($city)) {
                continue;
            }
            $id = (int) ($city['id'] ?? 0);
            $name = trim((string) ($city['name_fa'] ?? $city['name'] ?? ''));
            if ($id > 0 && $name !== '') {
                $valid[] = ['id' => $id, 'name' => $name];
            }
        }

        $page = max(0, $page);
        $totalPages = max(1, (int) ceil(count($valid) / self::CITY_PAGE_SIZE));
        if ($page >= $totalPages) {
            $page = $totalPages - 1;
        }
        $slice = array_slice($valid, $page * self::CITY_PAGE_SIZE, self::CITY_PAGE_SIZE);

        $this->conversations->updateState(
            $conversation,
            ConversationState::ProfileWizard,
            new ConversationContext([
                'bot_product' => true,
                'profile_edit' => 'loc',
                'profile_edit_province_id' => $provinceId,
            ]),
        );

        $rows = [];
        $row = [];
        foreach ($slice as $city) {
            $row[] = [
                'text' => $city['name'],
                'callback_data' => self::CALLBACK_PREFIX.'city:'.$city['id'],
            ];
            if (count($row) === 2) {
                $rows[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $rows[] = $row;
        }

        $pager = [];
        if ($page > 0) {
            $pager[] = [
                'text' => '◀️',
                'callback_data' => self::CALLBACK_PREFIX.'citypage:'.$provinceId.':'.($page - 1),
            ];
        }
        if ($page < $totalPages - 1) {
            $pager[] = [
                'text' => '▶️',
                'callback_data' => self::CALLBACK_PREFIX.'citypage:'.$provinceId.':'.($page + 1),
            ];
        }
        if ($pager !== []) {
            $rows[] = $pager;
        }
        $rows[] = [
            ['text' => '↩️ استان‌ها', 'callback_data' => self::CALLBACK_PREFIX.'loc'],
            ['text' => '🏠 منوی اصلی', 'callback_data' => 'bp:home'],
        ];

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::askCity(),
            ['reply_markup' => $this->keyboard->inlineKeyboard($rows)],
        );

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payloadFromTextStep(string $step, string $text): ?array
    {
        return match ($step) {
            'name' => (static function () use ($text): array {
                $value = DisplayNameValidator::assertValid($text);

                return ['display_name' => $value];
            })(),
            'bio' => ['bio' => $text === '-' ? '' : $text],
            'self' => ['self_text' => $text === '-' ? '' : $text],
            'desired' => ['desired_text' => $text === '-' ? '' : $text],
            'height' => (static function () use ($text): array {
                if (! preg_match('/^\d{2,3}$/', $text)) {
                    throw new \InvalidArgumentException('قد را به سانتی‌متر وارد کن (مثلاً ۱۷۵).');
                }
                $height = (int) $text;
                if ($height < 100 || $height > 250) {
                    throw new \InvalidArgumentException('قد باید بین ۱۰۰ تا ۲۵۰ باشد.');
                }

                return ['height' => $height];
            })(),
            'birth' => ['birth_date' => $this->parseBirthDate($text)],
            default => null,
        };
    }

    private function parseBirthDate(string $text): string
    {
        $text = str_replace(['-', '.', ' '], '/', trim($text));
        if (! preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $text, $m)) {
            throw new \InvalidArgumentException('تاریخ را شمسی وارد کن؛ مثل ۱۳۷۵/۰۵/۱۲');
        }

        $jy = (int) $m[1];
        $jm = (int) $m[2];
        $jd = (int) $m[3];
        if ($jy < 1300 || $jy > 1410 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) {
            throw new \InvalidArgumentException('تاریخ تولد معتبر نیست.');
        }

        [$gy, $gm, $gd] = JalaliCalendar::jalaliToGregorian($jy, $jm, $jd);

        return JalaliCalendar::gregorianDateString($gy, $gm, $gd);
    }

    private function handlePhotoUpload(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $fileId = $update->photoFileId ?? $update->mediaFileId;
        if ($fileId === null || $fileId === '') {
            $this->telegram->sendMessage(
                $update->externalUserId,
                BotProductMessages::askPrimaryPhoto(),
            );

            return true;
        }

        $downloaded = $this->files->download($fileId, 'profile.jpg');
        if ($downloaded === null || $downloaded->contents === '') {
            $this->telegram->sendMessage(
                $update->externalUserId,
                BotProductMessages::profileUpdateFailed(),
            );

            return true;
        }

        try {
            $this->profilePhotos->uploadPrimaryPhoto($update->externalUserId, [
                'contents' => $downloaded->contents,
                'fileName' => $downloaded->fileName !== '' ? $downloaded->fileName : 'profile.jpg',
                'mimeType' => $downloaded->mimeType,
            ]);
        } catch (BusinessRuleException $e) {
            if ($e->errorCode === PrimaryFacePolicy::NO_FACE_DETECTED_CODE
                || $e->errorCode === PrimaryFacePolicy::REQUIRES_FACE_CODE) {
                $this->telegram->sendMessage(
                    $update->externalUserId,
                    BotProductMessages::primaryPhotoNeedsFace(),
                    $this->menuBuilder->buildOpenAppButton(),
                );

                return true;
            }
            Log::warning('bot_product_profile_photo_upload_failed', [
                'external_user_id' => $update->externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $update->externalUserId,
                BotProductMessages::profileUpdateFailed(),
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('bot_product_profile_photo_upload_failed', [
                'external_user_id' => $update->externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $update->externalUserId,
                BotProductMessages::profileUpdateFailed(),
            );

            return true;
        }

        return $this->finishEdit($conversation, $update->externalUserId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function saveAndRefresh(
        TelegramConversation $conversation,
        string $externalUserId,
        array $payload,
    ): bool {
        try {
            $this->api->updateProfile($externalUserId, $payload);
        } catch (\Throwable $e) {
            Log::warning('bot_product_profile_update_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::profileUpdateFailed());

            return true;
        }

        return $this->finishEdit($conversation, $externalUserId);
    }

    private function finishEdit(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext(['bot_product' => true]),
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::profileUpdated(),
            $this->menuBuilder->buildPreviewMainMenu(),
        );

        $fresh = $this->conversations->findByExternalUserId($externalUserId);
        if ($fresh !== null) {
            $this->show($fresh, $externalUserId);
        }

        return true;
    }

    private function locationLabel(mixed $location): string
    {
        if (is_string($location)) {
            return trim($location);
        }
        if (! is_array($location)) {
            return '';
        }

        return trim((string) ($location['name_fa'] ?? $location['name'] ?? ''));
    }

    private function normalizeDigits(string $value): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $latin = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace([...$persian, ...$arabic], [...$latin, ...$latin], $value);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
