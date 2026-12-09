<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CoreApiException;
use App\Exceptions\PlanGateException;
use App\Models\TelegramConversation;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Support\PrimaryFacePolicy;
use Illuminate\Support\Facades\Log;

/**
 * Bot search: mode picker → inline result list → profile card with like / direct message.
 */
class BotDiscoveryFlow
{
    public const CALLBACK_PREFIX = 'bp:srch:';

    private const MAX_LIST = 12;

    private const DM_MAX_LENGTH = 5000;

    public function __construct(
        private readonly BotMemberApi $api,
        private readonly MemberResponseMapper $mapper,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly BotMenuBuilder $menuBuilder,
        private readonly BotProfilePhotoSender $photos,
        private readonly MiniAppUrlBuilder $miniAppUrls,
    ) {}

    public function start(TelegramConversation $conversation, string $externalUserId): void
    {
        $this->conversations->updateState(
            $conversation,
            ConversationState::DiscoveryBrowse,
            new ConversationContext([
                'bot_product' => true,
                'search_users' => [],
                'search_mode' => null,
            ]),
        );

        // Inline UI can't share reply_markup with ReplyKeyboardRemove — hide bottom menu first.
        $this->telegram->sendMessage(
            $externalUserId,
            '🔍 جستجو',
            $this->menuBuilder->buildRemoveReplyKeyboard(),
        );
        $this->showModePicker($externalUserId);
    }

    public function handleCallback(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $data = (string) $update->callbackData;

        // Legacy prefix from earlier bot search cards.
        if (str_starts_with($data, 'bp:disc:')) {
            if ($update->callbackQueryId !== null) {
                $this->telegram->answerCallbackQuery($update->callbackQueryId);
            }
            $this->showModePicker($update->externalUserId);

            return true;
        }

        if (! str_starts_with($data, self::CALLBACK_PREFIX)) {
            return false;
        }

        $rest = substr($data, strlen(self::CALLBACK_PREFIX));
        $isLike = str_starts_with($rest, 'like:');
        $isBrowseStep = $rest === 'next' || $rest === 'prev';

        // Like / browse feedback uses answerCallbackQuery with text; answer later there.
        if ($update->callbackQueryId !== null && ! $isLike && ! $isBrowseStep) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }

        return match (true) {
            $rest === 'home' => $this->returnHome($conversation, $update->externalUserId),
            $rest === 'menu' => $this->ackShowMenu($update->externalUserId),
            $rest === 'all', $rest === 'list' => $this->reshowList($conversation, $update->externalUserId),
            $rest === 'next' => $this->browseStep($conversation, $update, +1),
            $rest === 'prev' => $this->browseStep($conversation, $update, -1),
            $rest === 'dmcancel' => $this->cancelDirectMessage($conversation, $update->externalUserId),
            str_starts_with($rest, 'm:') => $this->runMode($conversation, $update->externalUserId, substr($rest, 2)),
            str_starts_with($rest, 'o:') => $this->openCard($conversation, $update->externalUserId, (int) substr($rest, 2)),
            str_starts_with($rest, 'like:') => $this->like($conversation, $update, (int) substr($rest, 5)),
            str_starts_with($rest, 'dm:') => $this->beginDirectMessage($conversation, $update->externalUserId, (int) substr($rest, 3)),
            // Legacy alias from older «درخواست چت» cards.
            str_starts_with($rest, 'req:') => $this->beginDirectMessage($conversation, $update->externalUserId, (int) substr($rest, 4)),
            default => true,
        };
    }

    /**
     * Capture free-text while composing a Mini App-style direct message.
     */
    public function handleComposeMessage(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        if ($conversation->stateEnum() !== ConversationState::DiscoveryBrowse) {
            return false;
        }

        $ctx = $conversation->contextDto();
        $targetId = (int) $ctx->get('dm_target_user_id', 0);
        if ($targetId <= 0) {
            return false;
        }

        $text = trim((string) ($update->text ?? ''));
        if ($text === '' || BotMenuLabels::isKnownButton($text) || str_starts_with($text, '/')) {
            return false;
        }

        return $this->sendDirectMessage($conversation, $update->externalUserId, $targetId, $text);
    }

    private function returnHome(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext(['bot_product' => true]),
        );
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::backToMenu(),
            $this->menuBuilder->buildPreviewMainMenu(),
        );

        return true;
    }

    private function ackShowMenu(string $externalUserId): bool
    {
        $this->showModePicker($externalUserId);

        return true;
    }

    private function showModePicker(string $externalUserId): void
    {
        // «شیشه‌ای» در تلگرام = ایموجی + متن شفاف؛ استایل واقعی ممکن نیست.
        $text = implode("\n", [
            '🔍 <b>جستجو</b>',
            '',
            'یکی از حالت‌های زیر رو انتخاب کن:',
            '',
            '🧊 هم‌استانی‌ها — فقط استان',
            '🎂 هم‌سن‌ها',
            '✨ کاربران جدید',
            '📍 افراد نزدیک — اول شهر',
        ]);

        $this->telegram->sendMessage(
            $externalUserId,
            $text,
            [
                'parse_mode' => 'HTML',
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [
                        ['text' => '🧊 هم‌استانی‌ها', 'callback_data' => self::CALLBACK_PREFIX.'m:prov'],
                        ['text' => '🎂 هم‌سن‌ها', 'callback_data' => self::CALLBACK_PREFIX.'m:age'],
                    ],
                    [
                        ['text' => '✨ کاربران جدید', 'callback_data' => self::CALLBACK_PREFIX.'m:new'],
                        ['text' => '📍 افراد نزدیک', 'callback_data' => self::CALLBACK_PREFIX.'m:near'],
                    ],
                    [
                        ['text' => '🏠 منوی اصلی', 'callback_data' => self::CALLBACK_PREFIX.'home'],
                    ],
                ]),
            ],
        );
    }

    private function runMode(TelegramConversation $conversation, string $externalUserId, string $mode): bool
    {
        $this->telegram->sendMessage($externalUserId, '⏳ در حال جستجو…');

        try {
            $users = match ($mode) {
                'prov' => $this->searchSameProvince($externalUserId),
                'age' => $this->searchSameAge($externalUserId),
                'near' => $this->searchNearby($externalUserId),
                'new' => $this->searchNewcomers($externalUserId),
                default => [],
            };
        } catch (PlanGateException) {
            $this->sendPlanGateMessage($externalUserId);

            return true;
        } catch (BusinessRuleException $e) {
            $this->telegram->sendMessage(
                $externalUserId,
                '⚠️ '.$e->getMessage(),
                [
                    'reply_markup' => $this->keyboard->inlineKeyboard([
                        [['text' => '🔍 بازگشت به حالت‌ها', 'callback_data' => self::CALLBACK_PREFIX.'menu']],
                    ]),
                ],
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('bot_product_search_mode_failed', [
                'external_user_id' => $externalUserId,
                'mode' => $mode,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::discoveryFailed()."\n\n<code>".$this->escape(mb_substr($e->getMessage(), 0, 280)).'</code>',
                array_merge($this->menuBuilder->buildPreviewMainMenu(), ['parse_mode' => 'HTML']),
            );

            return true;
        }

        $this->persistResults($conversation, $mode, $users, searchIndex: 0);
        if ($users === []) {
            $this->sendResultList($externalUserId, $this->modeTitle($mode), []);

            return true;
        }
        $this->showBrowseCard($conversation, $externalUserId);

        return true;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchSameProvince(string $externalUserId): array
    {
        $own = $this->ownMappedProfile($externalUserId);
        $provinceId = (int) ($own['province']['id'] ?? 0);

        if ($provinceId <= 0) {
            // Fall back to raw profile ids if mapper nested object is empty.
            $raw = $this->api->getProfile($externalUserId);
            $profile = $this->unwrapProfilePayload(is_array($raw) ? $raw : []);
            $provinceId = (int) ($profile['province_id'] ?? $profile['province']['id'] ?? 0);
        }

        if ($provinceId <= 0) {
            throw new BusinessRuleException('اول استان پروفایلت رو تو مینی‌اپ کامل کن.');
        }

        // Province-only soft filter on free discovery/list (no paid member-search).
        return $this->runDiscoveryBrowse($externalUserId, array_merge(
            ['province_id' => $provinceId],
            $this->requireOppositeGenderFilter($own),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchSameAge(string $externalUserId): array
    {
        $own = $this->ownMappedProfile($externalUserId);
        $age = (int) ($own['age'] ?? 0);

        if ($age <= 0) {
            throw new BusinessRuleException('سن پروفایلت مشخص نیست؛ اول تو مینی‌اپ کاملش کن.');
        }

        return $this->runDiscoveryBrowse($externalUserId, array_merge(
            [
                'age_min' => max(18, $age - 2),
                'age_max' => $age + 2,
            ],
            $this->requireOppositeGenderFilter($own),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchNearby(string $externalUserId): array
    {
        $own = $this->ownMappedProfile($externalUserId);
        $provinceId = (int) ($own['province']['id'] ?? 0);
        $cityId = (int) ($own['city']['id'] ?? 0);

        if ($cityId <= 0 && $provinceId <= 0) {
            $raw = $this->api->getProfile($externalUserId);
            $profile = $this->unwrapProfilePayload(is_array($raw) ? $raw : []);
            $provinceId = (int) ($profile['province_id'] ?? $profile['province']['id'] ?? 0);
            $cityId = (int) ($profile['city_id'] ?? $profile['city']['id'] ?? 0);
        }

        if ($cityId <= 0 && $provinceId <= 0) {
            throw new BusinessRuleException('موقعیت پروفایلت کامل نیست؛ اول شهر/استان رو تو مینی‌اپ تنظیم کن.');
        }

        $filters = $this->requireOppositeGenderFilter($own);
        if ($provinceId > 0) {
            $filters['province_id'] = $provinceId;
        }
        if ($cityId > 0) {
            $filters['city_id'] = $cityId;
        }

        $users = $this->runDiscoveryBrowse($externalUserId, $filters);

        // Broaden to province if city filter is empty.
        if ($users === [] && $cityId > 0 && $provinceId > 0) {
            $users = $this->runDiscoveryBrowse($externalUserId, array_merge(
                ['province_id' => $provinceId],
                $this->requireOppositeGenderFilter($own),
            ));
        }

        return $users;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchNewcomers(string $externalUserId): array
    {
        $own = $this->ownMappedProfile($externalUserId);
        $wantGender = $this->requireOppositeGenderValue($own);
        $want = strtolower($wantGender);

        $raw = $this->api->discoveryList($externalUserId, 1);
        $items = $this->extractItems($raw);

        $newcomerItems = array_values(array_filter(
            $items,
            static function (array $item): bool {
                $slot = (string) ($item['slot_type'] ?? $item['slot'] ?? '');

                return strcasecmp($slot, 'Newcomer') === 0;
            },
        ));

        $picked = $newcomerItems !== [] ? $newcomerItems : $items;
        $picked = array_values(array_filter(
            $picked,
            fn (array $item): bool => $this->itemGenderNormalized($item) === $want,
        ));

        $mapped = $this->mapper->mapUserList($picked, [
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => max(1, count($picked)),
            'total' => count($picked),
        ], 0);

        $users = $this->enrichUsersFromRawItems($mapped['users'] ?? [], $picked);
        $users = $this->filterMappedUsersByGender($users, $wantGender);

        return array_slice($this->slimUsers($users), 0, self::MAX_LIST);
    }

    /**
     * Same gender filter as Mini App discovery when user picks مرد/زن.
     * Core gender enum: Male / Female.
     *
     * @param  array<string, mixed>  $ownMappedProfile
     * @return array{gender: string}
     */
    private function requireOppositeGenderFilter(array $ownMappedProfile): array
    {
        return ['gender' => $this->requireOppositeGenderValue($ownMappedProfile)];
    }

    /**
     * @param  array<string, mixed>  $ownMappedProfile
     */
    private function requireOppositeGenderValue(array $ownMappedProfile): string
    {
        $gender = $this->oppositeGenderValue($ownMappedProfile);
        if ($gender === null) {
            throw new BusinessRuleException('اول جنسیت پروفایلت رو تو مینی‌اپ کامل کن.');
        }

        return $gender;
    }

    /**
     * Core gender enum: Male / Female / Other.
     *
     * @param  array<string, mixed>  $ownMappedProfile
     */
    private function oppositeGenderValue(array $ownMappedProfile): ?string
    {
        $gender = strtolower(trim((string) ($ownMappedProfile['gender'] ?? '')));

        return match ($gender) {
            'male', 'm', 'پسر', 'مرد' => 'Female',
            'female', 'f', 'دختر', 'زن' => 'Male',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemGenderNormalized(array $item): string
    {
        foreach ([
            $item['gender'] ?? null,
            is_array($item['profile'] ?? null) ? ($item['profile']['gender'] ?? null) : null,
            is_array($item['user'] ?? null) ? ($item['user']['gender'] ?? null) : null,
        ] as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }

            $value = strtolower(trim((string) $candidate));

            return match ($value) {
                'male', 'm', 'پسر', 'مرد' => 'male',
                'female', 'f', 'دختر', 'زن' => 'female',
                default => $value,
            };
        }

        return '';
    }

    /**
     * @param  list<array<string, mixed>>  $users
     * @return list<array<string, mixed>>
     */
    private function filterMappedUsersByGender(array $users, string $wantCoreGender): array
    {
        $want = strtolower($wantCoreGender);

        return array_values(array_filter(
            $users,
            static function (array $user) use ($want): bool {
                $gender = strtolower(trim((string) ($user['gender'] ?? '')));

                return $gender !== '' && $gender === $want;
            },
        ));
    }

    /**
     * Free discovery/list browse with optional client-side soft filters.
     * Replaces retired paid Core member-search.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function runDiscoveryBrowse(string $externalUserId, array $filters = []): array
    {
        $raw = $this->api->discoveryList($externalUserId, 1);
        $items = $this->extractItems($raw);

        $wantGender = isset($filters['gender']) ? (string) $filters['gender'] : '';
        if ($wantGender !== '') {
            $want = strtolower($wantGender);
            $items = array_values(array_filter(
                $items,
                fn (array $item): bool => $this->itemGenderNormalized($item) === $want,
            ));
        }

        $softFiltered = $this->applyDiscoverySoftFilters($items, $filters);
        if ($softFiltered !== []) {
            $items = $softFiltered;
        }

        $mapped = $this->mapper->mapUserList($items, [
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => max(1, count($items)),
            'total' => count($items),
        ], 0);

        $users = $this->enrichUsersFromRawItems($mapped['users'] ?? [], $items);

        // Safety net: never show same-gender results even if Core ignores the filter.
        if ($wantGender !== '') {
            $users = $this->filterMappedUsersByGender($users, $wantGender);
        }

        return array_slice($this->slimUsers($users), 0, self::MAX_LIST);
    }

    /**
     * Soft client-side filters; empty result means "no match for this filter"
     * so callers can fall back to gender-only discovery.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function applyDiscoverySoftFilters(array $items, array $filters): array
    {
        $filtered = $items;

        if (isset($filters['province_id'])) {
            $provinceId = (int) $filters['province_id'];
            $filtered = array_values(array_filter(
                $filtered,
                fn (array $item): bool => $this->itemProvinceId($item) === $provinceId,
            ));
        }

        if (isset($filters['city_id'])) {
            $cityId = (int) $filters['city_id'];
            $filtered = array_values(array_filter(
                $filtered,
                fn (array $item): bool => $this->itemCityId($item) === $cityId,
            ));
        }

        if (isset($filters['age_min']) || isset($filters['age_max'])) {
            $ageMin = isset($filters['age_min']) ? (int) $filters['age_min'] : null;
            $ageMax = isset($filters['age_max']) ? (int) $filters['age_max'] : null;
            $filtered = array_values(array_filter(
                $filtered,
                function (array $item) use ($ageMin, $ageMax): bool {
                    $age = $this->itemAge($item);
                    if ($age === null) {
                        return false;
                    }
                    if ($ageMin !== null && $age < $ageMin) {
                        return false;
                    }
                    if ($ageMax !== null && $age > $ageMax) {
                        return false;
                    }

                    return true;
                },
            ));
        }

        return $filtered;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemProvinceId(array $item): int
    {
        foreach ([
            $item['province_id'] ?? null,
            is_array($item['province'] ?? null) ? ($item['province']['id'] ?? null) : null,
            is_array($item['profile'] ?? null) ? ($item['profile']['province_id'] ?? null) : null,
            is_array($item['profile']['province'] ?? null) ? ($item['profile']['province']['id'] ?? null) : null,
            is_array($item['user'] ?? null) ? ($item['user']['province_id'] ?? null) : null,
            is_array($item['user']['province'] ?? null) ? ($item['user']['province']['id'] ?? null) : null,
        ] as $candidate) {
            if ($candidate !== null && (int) $candidate > 0) {
                return (int) $candidate;
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemCityId(array $item): int
    {
        foreach ([
            $item['city_id'] ?? null,
            is_array($item['city'] ?? null) ? ($item['city']['id'] ?? null) : null,
            is_array($item['profile'] ?? null) ? ($item['profile']['city_id'] ?? null) : null,
            is_array($item['profile']['city'] ?? null) ? ($item['profile']['city']['id'] ?? null) : null,
            is_array($item['user'] ?? null) ? ($item['user']['city_id'] ?? null) : null,
            is_array($item['user']['city'] ?? null) ? ($item['user']['city']['id'] ?? null) : null,
        ] as $candidate) {
            if ($candidate !== null && (int) $candidate > 0) {
                return (int) $candidate;
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemAge(array $item): ?int
    {
        foreach ([
            $item['age'] ?? null,
            is_array($item['profile'] ?? null) ? ($item['profile']['age'] ?? null) : null,
            is_array($item['user'] ?? null) ? ($item['user']['age'] ?? null) : null,
        ] as $candidate) {
            if ($candidate !== null && $candidate !== '' && is_numeric($candidate)) {
                return (int) $candidate;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function ownMappedProfile(string $externalUserId): array
    {
        $raw = $this->api->getProfile($externalUserId);
        $profile = $this->unwrapProfilePayload(is_array($raw) ? $raw : []);

        return $this->mapper->mapOwnProfile($profile);
    }

    /**
     * @param  list<array<string, mixed>>  $users
     */
    private function persistResults(
        TelegramConversation $conversation,
        string $mode,
        array $users,
        int $searchIndex = 0,
    ): void {
        $this->conversations->updateState(
            $conversation,
            ConversationState::DiscoveryBrowse,
            new ConversationContext([
                'bot_product' => true,
                'search_mode' => $mode,
                'search_users' => $users,
                'search_index' => max(0, $searchIndex),
            ]),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $users
     */
    private function sendResultList(string $externalUserId, string $title, array $users): void
    {
        if ($users === []) {
            $this->telegram->sendMessage(
                $externalUserId,
                $title."\n\n".BotProductMessages::discoveryEmpty(),
                [
                    'reply_markup' => $this->keyboard->inlineKeyboard([
                        [
                            ['text' => '🔍 حالت‌های دیگر', 'callback_data' => self::CALLBACK_PREFIX.'menu'],
                            ['text' => '🏠 منوی اصلی', 'callback_data' => self::CALLBACK_PREFIX.'home'],
                        ],
                    ]),
                ],
            );

            return;
        }

        $rows = [];
        foreach ($users as $user) {
            $userId = (int) ($user['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }
            $rows[] = [[
                'text' => $this->listButtonLabel($user),
                'callback_data' => self::CALLBACK_PREFIX.'o:'.$userId,
            ]];
        }

        $rows[] = [
            ['text' => '🔍 حالت‌های دیگر', 'callback_data' => self::CALLBACK_PREFIX.'menu'],
            ['text' => '🏠 منوی اصلی', 'callback_data' => self::CALLBACK_PREFIX.'home'],
        ];

        $this->telegram->sendMessage(
            $externalUserId,
            $title,
            ['reply_markup' => $this->keyboard->inlineKeyboard($rows)],
        );
    }

    private function browseStep(TelegramConversation $conversation, TelegramUpdateData $update, int $delta): bool
    {
        if ($update->callbackQueryId !== null) {
            try {
                $this->telegram->answerCallbackQuery($update->callbackQueryId, [
                    'text' => '⏳ در حال بارگذاری…',
                ]);
            } catch (\Throwable) {
                // ignore — still replace the card
            }
        }

        if ($update->messageId !== null && $update->messageId > 0) {
            try {
                $this->telegram->deleteMessage($update->externalUserId, $update->messageId);
            } catch (\Throwable $e) {
                Log::info('bot_product_browse_delete_failed', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $users = $conversation->contextDto()->get('search_users', []);
        if (! is_array($users) || $users === []) {
            $this->showModePicker($update->externalUserId);

            return true;
        }

        $total = count($users);
        $index = (int) $conversation->contextDto()->get('search_index', 0) + $delta;
        if ($index < 0) {
            $index = 0;
        }
        if ($index >= $total) {
            $index = $total - 1;
        }

        $mode = (string) $conversation->contextDto()->get('search_mode', '');
        $this->persistResults($conversation, $mode, $users, searchIndex: $index);
        $this->showBrowseCard($conversation, $update->externalUserId);

        return true;
    }

    private function showBrowseCard(TelegramConversation $conversation, string $externalUserId): bool
    {
        $users = $conversation->contextDto()->get('search_users', []);
        if (! is_array($users) || $users === []) {
            $this->showModePicker($externalUserId);

            return true;
        }

        $total = count($users);
        $index = (int) $conversation->contextDto()->get('search_index', 0);
        if ($index < 0 || $index >= $total) {
            $index = 0;
            $mode = (string) $conversation->contextDto()->get('search_mode', '');
            $this->persistResults($conversation, $mode, $users, searchIndex: 0);
        }

        $seed = is_array($users[$index] ?? null) ? $users[$index] : [];
        $userId = (int) ($seed['user_id'] ?? 0);
        if ($userId <= 0) {
            $this->telegram->sendMessage($externalUserId, 'پروفایل این کاربر الان در دسترس نیست.');

            return true;
        }

        $mapped = $this->loadCardProfile($externalUserId, $userId, $seed);
        $mode = (string) $conversation->contextDto()->get('search_mode', '');
        $this->sendProfileCard($externalUserId, $mapped, [
            'index' => $index,
            'total' => $total,
            'title' => $this->modeTitle($mode),
        ]);

        return true;
    }

    private function modeTitle(string $mode): string
    {
        return match ($mode) {
            'prov' => '🧊 هم‌استانی‌ها',
            'age' => '🎂 هم‌سن‌ها',
            'near' => '📍 افراد نزدیک',
            'new' => '✨ کاربران جدید',
            default => '🔍 نتایج',
        };
    }

    private function reshowList(TelegramConversation $conversation, string $externalUserId): bool
    {
        $ctx = $conversation->contextDto();
        $users = $ctx->get('search_users', []);
        $mode = (string) $ctx->get('search_mode', '');

        if (! is_array($users) || $users === []) {
            $this->showModePicker($externalUserId);

            return true;
        }

        $this->sendResultList($externalUserId, $this->modeTitle($mode), $users);

        return true;
    }

    private function openCard(TelegramConversation $conversation, string $externalUserId, int $userId): bool
    {
        if ($userId <= 0) {
            return true;
        }

        $users = $conversation->contextDto()->get('search_users', []);
        $mode = (string) $conversation->contextDto()->get('search_mode', '');
        if (is_array($users) && $users !== []) {
            foreach ($users as $i => $user) {
                if (is_array($user) && (int) ($user['user_id'] ?? 0) === $userId) {
                    $this->persistResults($conversation, $mode, $users, searchIndex: (int) $i);
                    break;
                }
            }
        }

        return $this->showBrowseCard($conversation, $externalUserId);
    }

    /**
     * @param  array<string, mixed>  $seed
     * @return array<string, mixed>
     */
    private function loadCardProfile(string $externalUserId, int $userId, array $seed): array
    {
        $mapped = $seed;

        try {
            $raw = $this->api->getPublicProfile($externalUserId, $userId);
            $profile = $this->unwrapProfilePayload($raw);
            if ($profile !== []) {
                $wrapped = $this->mapper->mapPublicProfile($profile, fallbackUserId: $userId);
                $fromApi = is_array($wrapped['profile'] ?? null) ? $wrapped['profile'] : [];
                $mapped = $this->mergeProfileCard($seed, $fromApi, $profile);
            }
        } catch (\Throwable $e) {
            Log::warning('bot_product_search_profile_failed', [
                'external_user_id' => $externalUserId,
                'user_id' => $userId,
                'message' => $e->getMessage(),
            ]);
        }

        if ($mapped === []) {
            return ['user_id' => $userId];
        }

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $user
     * @param  array{index: int, total: int, title?: string}|null  $browse
     */
    private function sendProfileCard(string $externalUserId, array $user, ?array $browse = null): void
    {
        $userId = (int) ($user['user_id'] ?? 0);
        $name = trim((string) ($user['display_name'] ?? ''));
        if ($name === '') {
            $name = 'ناشناس';
        }
        $age = isset($user['age']) && $user['age'] !== null && $user['age'] !== ''
            ? (string) $user['age']
            : null;
        $height = isset($user['height']) && is_numeric($user['height'])
            ? (int) $user['height']
            : null;
        $gender = trim((string) ($user['gender_label'] ?? ''));
        $city = $this->locationName($user['city'] ?? null);
        $province = $this->locationName($user['province'] ?? null);
        $bio = trim((string) ($user['bio'] ?? ''));
        $liked = ! empty($user['liked']);
        $verified = ! empty($user['is_verified']);
        $location = trim($city.($city !== '' && $province !== '' ? '، ' : '').$province);
        $tagNames = $this->tagNames($user);

        $captionParts = [];
        if ($browse !== null) {
            $browseTitle = trim((string) ($browse['title'] ?? ''));
            $pos = ((int) $browse['index']) + 1;
            $total = max(1, (int) $browse['total']);
            if ($browseTitle !== '') {
                $captionParts[] = $this->escape($browseTitle).' · '.$pos.'/'.$total;
            } else {
                $captionParts[] = $pos.'/'.$total;
            }
            $captionParts[] = '';
        }

        $title = '👤 <b>'.$this->escape($name).'</b>';
        if ($verified) {
            $title .= ' ✓';
        }
        $captionParts[] = $title;

        $meta = array_values(array_filter([
            $age !== null ? $age.' سال' : null,
            $height !== null && $height >= 100 ? $height.' سانتی‌متر' : null,
            $gender !== '' ? $gender : null,
            $location !== '' ? $location : null,
        ]));

        if ($meta !== []) {
            $captionParts[] = '📌 '.$this->escape(implode(' · ', $meta));
        }
        if ($bio !== '') {
            $captionParts[] = '';
            $captionParts[] = $this->escape(mb_substr($bio, 0, 400));
        }
        if ($tagNames !== []) {
            $captionParts[] = '';
            $captionParts[] = '🏷 '.$this->escape(mb_substr(implode(' · ', $tagNames), 0, 300));
        }

        $caption = implode("\n", $captionParts);

        $actions = [];
        if ($userId > 0 && ! $liked) {
            $actions[] = ['text' => '👍🏻 لایک', 'callback_data' => self::CALLBACK_PREFIX.'like:'.$userId];
        }
        if ($userId > 0) {
            $actions[] = ['text' => '💬 ارسال پیام', 'callback_data' => self::CALLBACK_PREFIX.'dm:'.$userId];
        }

        $keyboard = [];
        if ($actions !== []) {
            $keyboard[] = $actions;
        }

        if ($browse !== null) {
            $index = (int) $browse['index'];
            $total = max(1, (int) $browse['total']);
            $pager = [];
            if ($index > 0) {
                $pager[] = ['text' => '◀️ قبلی', 'callback_data' => self::CALLBACK_PREFIX.'prev'];
            }
            if ($index < $total - 1) {
                $pager[] = ['text' => 'بعدی ▶️', 'callback_data' => self::CALLBACK_PREFIX.'next'];
            }
            if ($pager !== []) {
                $keyboard[] = $pager;
            }
            $keyboard[] = [['text' => '📋 نمایش همه', 'callback_data' => self::CALLBACK_PREFIX.'all']];
        }

        $keyboard[] = [
            ['text' => '🔍 حالت‌ها', 'callback_data' => self::CALLBACK_PREFIX.'menu'],
            ['text' => '🏠 منو', 'callback_data' => self::CALLBACK_PREFIX.'home'],
        ];

        $markup = ['reply_markup' => $this->keyboard->inlineKeyboard($keyboard), 'parse_mode' => 'HTML'];

        // Telegram cannot reach Core-internal asset hosts — download on bot, then upload.
        $photoMessageId = $this->photos->send($externalUserId, $user, array_merge($markup, [
            'caption' => mb_substr($caption, 0, 1024),
        ]));
        if ($photoMessageId !== null) {
            return;
        }

        $this->telegram->sendMessage($externalUserId, $caption, $markup);
    }

    private function like(TelegramConversation $conversation, TelegramUpdateData $update, int $userId): bool
    {
        if ($userId <= 0) {
            $this->answerLikeToast($update, BotProductMessages::likeFailed(), alert: true);

            return true;
        }

        $cached = $this->findCachedUser($conversation, $userId);
        if (is_array($cached) && ! empty($cached['liked'])) {
            $this->answerLikeToast($update, BotProductMessages::alreadyLiked());

            return true;
        }

        try {
            $result = $this->api->sendLike($update->externalUserId, $userId);
        } catch (PlanGateException) {
            $this->answerLikeToast($update, BotProductMessages::likePlanGate(), alert: true);

            return true;
        } catch (BusinessRuleException $e) {
            $toast = $this->likeBusinessRuleToast($e);
            $this->answerLikeToast($update, $toast['text'], alert: $toast['alert']);
            if ($toast['mark_liked']) {
                $this->markCachedUserLiked($conversation, $userId);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('bot_product_search_like_failed', [
                'external_user_id' => $update->externalUserId,
                'user_id' => $userId,
                'message' => $e->getMessage(),
            ]);
            $this->answerLikeToast(
                $update,
                $this->shortErrorToast($e->getMessage(), BotProductMessages::likeFailed()),
                alert: true,
            );

            return true;
        }

        $this->markCachedUserLiked($conversation, $userId);

        $matched = ! empty($result['matched']);
        $this->answerLikeToast(
            $update,
            $matched ? BotProductMessages::likeMatched() : BotProductMessages::likeSent(),
            alert: $matched,
        );

        return true;
    }

    /**
     * @return array{text: string, alert: bool, mark_liked: bool}
     */
    private function likeBusinessRuleToast(BusinessRuleException $e): array
    {
        $code = (string) ($e->errorCode ?? '');
        $message = $e->getMessage();

        if ($code === 'like.already_liked' || preg_match('/already\s*liked/i', $message) === 1) {
            return [
                'text' => BotProductMessages::alreadyLiked(),
                'alert' => false,
                'mark_liked' => true,
            ];
        }

        if ($code === 'like.self' || preg_match('/\bself\b/i', $message) === 1) {
            return [
                'text' => BotProductMessages::likeSelf(),
                'alert' => true,
                'mark_liked' => false,
            ];
        }

        if (PrimaryFacePolicy::isSocialGateCode($code)) {
            return [
                'text' => BotProductMessages::primaryFaceRequired(),
                'alert' => true,
                'mark_liked' => false,
            ];
        }

        $text = trim($message);
        if ($text === '' || strlen($text) > 180) {
            $text = BotProductMessages::likeFailed();
        }

        return [
            'text' => mb_substr($text, 0, 200),
            'alert' => true,
            'mark_liked' => false,
        ];
    }

    private function answerLikeToast(TelegramUpdateData $update, string $text, bool $alert = false): void
    {
        if ($update->callbackQueryId === null) {
            return;
        }

        try {
            $this->telegram->answerCallbackQuery($update->callbackQueryId, [
                'text' => mb_substr($text, 0, 200),
                'show_alert' => $alert,
            ]);
        } catch (\Throwable $e) {
            Log::info('bot_product_like_toast_failed', ['message' => $e->getMessage()]);
        }
    }

    private function shortErrorToast(string $raw, string $fallback): string
    {
        $text = trim($raw);
        if ($text === '' || strlen($text) > 180) {
            return $fallback;
        }

        return mb_substr($text, 0, 200);
    }

    private function markCachedUserLiked(TelegramConversation $conversation, int $userId): void
    {
        $ctx = $conversation->contextDto()->toArray();
        $users = $ctx['search_users'] ?? [];
        if (! is_array($users)) {
            return;
        }

        $changed = false;
        foreach ($users as $index => $user) {
            if (! is_array($user) || (int) ($user['user_id'] ?? 0) !== $userId) {
                continue;
            }
            $users[$index]['liked'] = true;
            $changed = true;
        }

        if (! $changed) {
            return;
        }

        $ctx['search_users'] = $users;
        $this->conversations->updateState(
            $conversation,
            ConversationState::DiscoveryBrowse,
            new ConversationContext($ctx),
        );
    }

    private function beginDirectMessage(TelegramConversation $conversation, string $externalUserId, int $userId): bool
    {
        if ($userId <= 0) {
            return true;
        }

        $cached = $this->findCachedUser($conversation, $userId) ?? [];
        $name = trim((string) ($cached['display_name'] ?? ''));

        $ctx = $conversation->contextDto()->toArray();
        $ctx['bot_product'] = true;
        $ctx['dm_target_user_id'] = $userId;
        $ctx['dm_target_name'] = $name;

        $this->conversations->updateState(
            $conversation,
            ConversationState::DiscoveryBrowse,
            new ConversationContext($ctx),
        );

        $safeName = $this->escape($name !== '' ? $name : 'این کاربر');
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::askDirectMessage($safeName),
            [
                'parse_mode' => 'HTML',
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [['text' => '❌ انصراف', 'callback_data' => self::CALLBACK_PREFIX.'dmcancel']],
                ]),
            ],
        );

        return true;
    }

    private function cancelDirectMessage(TelegramConversation $conversation, string $externalUserId): bool
    {
        $ctx = $conversation->contextDto()->toArray();
        unset($ctx['dm_target_user_id'], $ctx['dm_target_name']);
        $this->conversations->updateState(
            $conversation,
            ConversationState::DiscoveryBrowse,
            new ConversationContext($ctx),
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::directMessageCancelled(),
            [
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [
                        ['text' => '📋 نمایش همه', 'callback_data' => self::CALLBACK_PREFIX.'all'],
                        ['text' => '🔍 حالت‌ها', 'callback_data' => self::CALLBACK_PREFIX.'menu'],
                    ],
                ]),
            ],
        );

        return true;
    }

    private function sendDirectMessage(
        TelegramConversation $conversation,
        string $externalUserId,
        int $targetUserId,
        string $body,
    ): bool {
        $body = trim($body);
        if ($body === '') {
            return true;
        }

        if (mb_strlen($body) > self::DM_MAX_LENGTH) {
            $this->telegram->sendMessage(
                $externalUserId,
                'متن پیام خیلی بلنده (حداکثر '.self::DM_MAX_LENGTH.' کاراکتر).',
            );

            return true;
        }

        try {
            $result = $this->api->sendDirectMessage($externalUserId, $targetUserId, $body);
        } catch (PlanGateException) {
            $this->sendPlanGateMessage($externalUserId);

            return true;
        } catch (BusinessRuleException $e) {
            $this->telegram->sendMessage($externalUserId, '⚠️ '.$e->getMessage());

            return true;
        } catch (CoreApiException $e) {
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::directMessageFailed()."\n<code>".$this->escape(mb_substr($e->getMessage(), 0, 200)).'</code>',
                ['parse_mode' => 'HTML'],
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('bot_product_direct_message_failed', [
                'external_user_id' => $externalUserId,
                'target_user_id' => $targetUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage($externalUserId, BotProductMessages::directMessageFailed());

            return true;
        }

        $ctx = $conversation->contextDto()->toArray();
        unset($ctx['dm_target_user_id'], $ctx['dm_target_name']);
        $this->conversations->updateState(
            $conversation,
            ConversationState::DiscoveryBrowse,
            new ConversationContext($ctx),
        );

        $sessionId = (int) ($result['session_id'] ?? 0);
        $cached = $this->findCachedUser($conversation, $targetUserId) ?? [];
        $hadExistingSession = (int) ($cached['chat_session_id'] ?? 0) > 0
            || (is_array($cached['chat_session'] ?? null) && (int) (($cached['chat_session']['session_id'] ?? 0)) > 0);
        $rows = [];
        if ($sessionId > 0) {
            $rows[] = [
                $this->keyboard->webAppInlineButton(
                    '💬 باز کردن گفتگو',
                    $this->miniAppUrls->buildChat($sessionId),
                ),
            ];
        }
        $rows[] = [
            ['text' => '📋 نمایش همه', 'callback_data' => self::CALLBACK_PREFIX.'all'],
            ['text' => '🔍 حالت‌ها', 'callback_data' => self::CALLBACK_PREFIX.'menu'],
        ];

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::directMessageSent(! $hadExistingSession),
            ['reply_markup' => $this->keyboard->inlineKeyboard($rows)],
        );

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findCachedUser(TelegramConversation $conversation, int $userId): ?array
    {
        $users = $conversation->contextDto()->get('search_users', []);
        if (! is_array($users)) {
            return null;
        }

        foreach ($users as $user) {
            if (is_array($user) && (int) ($user['user_id'] ?? 0) === $userId) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $user
     */
    private function listButtonLabel(array $user): string
    {
        $name = trim((string) ($user['display_name'] ?? ''));
        if ($name === '') {
            $name = 'ناشناس';
        }
        $age = isset($user['age']) && $user['age'] !== null && $user['age'] !== ''
            ? (string) $user['age']
            : '؟';
        $city = $this->locationName($user['city'] ?? null);
        $label = "👤 {$name} · {$age}";
        if ($city !== '') {
            $label .= " · {$city}";
        }

        return mb_substr($label, 0, 64);
    }

    /**
     * @param  list<array<string, mixed>>  $users
     * @return list<array<string, mixed>>
     */
    private function slimUsers(array $users): array
    {
        return array_values(array_map(static function (array $u): array {
            return [
                'user_id' => (int) ($u['user_id'] ?? 0),
                'display_name' => (string) ($u['display_name'] ?? ''),
                'age' => $u['age'] ?? null,
                'height' => $u['height'] ?? null,
                'gender' => $u['gender'] ?? null,
                'gender_label' => $u['gender_label'] ?? null,
                'bio' => (string) ($u['bio'] ?? ''),
                'tags' => $u['tags'] ?? [],
                'liked' => ! empty($u['liked']),
                'is_verified' => ! empty($u['is_verified']),
                'city' => $u['city'] ?? null,
                'province' => $u['province'] ?? null,
                'avatar_url' => $u['avatar_url'] ?? null,
                'avatar_path' => $u['avatar_path'] ?? null,
                'photos' => $u['photos'] ?? [],
                'slot_type' => $u['slot_type'] ?? null,
                'chat_session_id' => $u['chat_session_id'] ?? null,
                'chat_session' => $u['chat_session'] ?? null,
            ];
        }, $users));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    private function extractItems(array $raw): array
    {
        if (isset($raw['items']) && is_array($raw['items']) && array_is_list($raw['items'])) {
            return $this->listOfArrays($raw['items']);
        }

        if (isset($raw['data']) && is_array($raw['data'])) {
            if (array_is_list($raw['data'])) {
                return $this->listOfArrays($raw['data']);
            }

            // Nested envelope: { data: { items: [...] } }
            if (isset($raw['data']['items']) && is_array($raw['data']['items']) && array_is_list($raw['data']['items'])) {
                return $this->listOfArrays($raw['data']['items']);
            }
        }

        foreach (['users', 'members'] as $key) {
            if (isset($raw[$key]) && is_array($raw[$key]) && array_is_list($raw[$key])) {
                return $this->listOfArrays($raw[$key]);
            }
        }

        if ($raw !== [] && array_is_list($raw)) {
            return $this->listOfArrays($raw);
        }

        return [];
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private function listOfArrays(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            static fn (mixed $row): bool => is_array($row),
        ));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function unwrapProfilePayload(array $raw): array
    {
        if (isset($raw['profile']) && is_array($raw['profile'])) {
            return $raw['profile'];
        }

        if (isset($raw['data']) && is_array($raw['data']) && ! array_is_list($raw['data'])) {
            $data = $raw['data'];
            if (isset($data['profile']) && is_array($data['profile'])) {
                return $data['profile'];
            }
            if (isset($data['display_name']) || isset($data['id']) || isset($data['user_id'])) {
                return $data;
            }
        }

        return $raw;
    }

    /**
     * @param  list<array<string, mixed>>  $users
     * @param  list<array<string, mixed>>  $rawItems
     * @return list<array<string, mixed>>
     */
    private function enrichUsersFromRawItems(array $users, array $rawItems): array
    {
        $byId = [];
        foreach ($rawItems as $item) {
            $nested = is_array($item['profile'] ?? null) ? $item['profile'] : [];
            $merged = $nested !== [] ? array_merge($item, $nested) : $item;
            $id = (int) ($merged['user_id'] ?? $merged['id'] ?? 0);
            if ($id > 0) {
                $byId[$id] = $merged;
            }
        }

        foreach ($users as $index => $user) {
            $id = (int) ($user['user_id'] ?? 0);
            $raw = $byId[$id] ?? [];
            if ($raw === []) {
                continue;
            }

            foreach (['height', 'self_text', 'desired_text', 'liked', 'bio', 'avatar_path', 'avatar_url', 'chat_session_id', 'is_verified'] as $key) {
                if (! array_key_exists($key, $raw)) {
                    continue;
                }
                $current = $user[$key] ?? null;
                if ($current === null || $current === '') {
                    $users[$index][$key] = $raw[$key];
                }
            }
            if (($user['tags'] ?? []) === [] && (isset($raw['own_tags']) || isset($raw['tags']))) {
                $users[$index]['tags'] = $this->mapper->mapOwnProfile($raw)['tags'] ?? [];
            }
            if (isset($raw['chat_session']) && is_array($raw['chat_session']) && empty($user['chat_session'])) {
                $users[$index]['chat_session'] = $raw['chat_session'];
            }
        }

        return $users;
    }

    /**
     * @param  array<string, mixed>  $seed
     * @param  array<string, mixed>  $mapped
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function mergeProfileCard(array $seed, array $mapped, array $raw): array
    {
        $out = array_merge($seed, $mapped);

        // Public mapper may omit a few discovery card fields.
        foreach (['height', 'self_text', 'desired_text', 'liked', 'avatar_path', 'avatar_ref', 'chat_session_id'] as $key) {
            if (array_key_exists($key, $raw) && ($out[$key] ?? null) === null) {
                $out[$key] = $raw[$key];
            }
        }

        if (($out['tags'] ?? []) === [] && (isset($raw['own_tags']) || isset($raw['tags']))) {
            $out['tags'] = $this->mapper->mapOwnProfile($raw)['tags'] ?? [];
        }

        if (isset($raw['chat_session']) && is_array($raw['chat_session'])) {
            $out['chat_session'] = $raw['chat_session'];
        }

        if (! empty($raw['liked'])) {
            $out['liked'] = true;
        }

        if (trim((string) ($out['display_name'] ?? '')) === '' && trim((string) ($seed['display_name'] ?? '')) !== '') {
            $out['display_name'] = $seed['display_name'];
        }

        if (($out['age'] ?? null) === null && ($seed['age'] ?? null) !== null) {
            $out['age'] = $seed['age'];
        }

        if (($out['avatar_url'] ?? null) === null && ($seed['avatar_url'] ?? null) !== null) {
            $out['avatar_url'] = $seed['avatar_url'];
        }

        if (($out['avatar_path'] ?? null) === null && ($seed['avatar_path'] ?? null) !== null) {
            $out['avatar_path'] = $seed['avatar_path'];
        }

        // Keep a server-reachable candidate alongside any browser asset rewrite.
        $rawAvatar = $raw['avatar_url'] ?? null;
        if (is_string($rawAvatar) && str_starts_with($rawAvatar, 'http') && ($out['avatar_url'] ?? null) !== $rawAvatar) {
            $out['avatar_url_core'] = $rawAvatar;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $user
     * @return list<string>
     */
    private function tagNames(array $user): array
    {
        $tags = $user['tags'] ?? null;
        if (! is_array($tags)) {
            return [];
        }

        $names = [];
        foreach ($tags as $tag) {
            if (! is_array($tag)) {
                continue;
            }
            $name = trim((string) ($tag['name'] ?? $tag['localized_name'] ?? $tag['label'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    private function locationName(mixed $location): string
    {
        if (is_string($location)) {
            return trim($location);
        }

        if (! is_array($location)) {
            return '';
        }

        return trim((string) ($location['name_fa'] ?? $location['name'] ?? ''));
    }

    private function sendPlanGateMessage(string $externalUserId): void
    {
        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::planGate(),
            [
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [
                        $this->keyboard->webAppInlineButton(
                            '💎 مشاهده پلن‌ها',
                            $this->miniAppUrls->buildPlans(),
                        ),
                    ],
                    [
                        ['text' => '🔍 بازگشت به حالت‌ها', 'callback_data' => self::CALLBACK_PREFIX.'menu'],
                        ['text' => '🏠 منوی اصلی', 'callback_data' => self::CALLBACK_PREFIX.'home'],
                    ],
                ]),
            ],
        );
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
