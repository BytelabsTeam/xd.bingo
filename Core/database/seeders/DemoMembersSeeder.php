<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\Gender;
use App\Enums\Platform;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Enums\VerificationStatus;
use App\Models\AiOnboardingSession;
use App\Models\City;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Tags\TagAssignmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local-only pool of ~72 members with diverse statuses, tags, photos, and
 * activity so admin lists and member analytics have realistic demographics
 * without chat or coin-transaction data.
 */
class DemoMembersSeeder extends Seeder
{
    private const TARGET_COUNT = 72;

    /** @var list<int> */
    private const AGE_OFFSETS = [20, 22, 24, 27, 29, 32, 36, 38, 42, 48, 52, 55];

    /** @var list<int> */
    private const WALLET_BALANCES = [50, 80, 100, 150, 200, 350, 500];

    /**
     * Persian tag pools keyed by TagType value.
     *
     * @var array<string, list<string>>
     */
    private const TAG_POOL = [
        TagType::Personality->value => ['برون‌گرا', 'اهل گفتگو', 'آرام', 'شوخ‌طبع'],
        TagType::Habits->value => ['اهل ورزش', 'سحرخیز', 'منظم'],
        TagType::Lifestyle->value => ['اهل سفر', 'ماجراجو', 'خانه‌دوست'],
        TagType::Interests->value => ['اهل کتاب', 'علاقه‌مند به موسیقی'],
        TagType::Values->value => ['صادق', 'وفادار'],
        TagType::Behavior->value => ['پاسخ‌گو', 'محتاط در چت', 'فعال در گفتگو'],
    ];

    public function run(TagAssignmentService $tagAssignments): void
    {
        $names = json_decode(
            file_get_contents(database_path('data/persian_names.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $cities = City::query()->with('province')->orderBy('id')->get();
        if ($cities->isEmpty()) {
            return;
        }

        $password = Hash::make('12345678');
        $firstNames = $names['first'];
        $lastNames = $names['last'];

        for ($i = 0; $i < self::TARGET_COUNT; $i++) {
            $city = $cities[$i % $cities->count()];
            $displayName = $firstNames[$i % count($firstNames)]
                .' '
                .$lastNames[intdiv($i, count($firstNames)) % count($lastNames)];

            $gender = $this->genderForIndex($i);
            $accountStatus = $this->accountStatusForIndex($i);
            $onboardingCompleted = $i % 6 !== 0; // ~17% incomplete
            $isVerified = $i % 5 === 0;
            $verificationRejected = ! $isVerified && $i % 11 === 0;
            $hasBio = $i % 4 !== 0;
            $profileHidden = $i % 17 === 0;
            $isBeta = $i % 13 === 0;
            $activePlatform = $this->activePlatformForIndex($i);
            $createdAt = now()->subDays(10 + ($i % 60))->subHours($i % 12);
            $lastActiveAt = $this->lastActiveAtForIndex($i);
            $walletBalance = self::WALLET_BALANCES[$i % count(self::WALLET_BALANCES)];

            $attrs = [
                'display_name' => $displayName,
                'email' => "member-{$i}@stage.nahsenas.local",
                'password' => $password,
                'gender' => $gender,
                'birth_date' => now()->subYears(self::AGE_OFFSETS[$i % count(self::AGE_OFFSETS)])->subDays($i % 28),
                'province_id' => $city->province_id,
                'city_id' => $city->id,
                'bio' => $hasBio ? 'علاقه‌مند به گفتگو و آشنایی با افراد جدید.' : null,
                'verification_status' => $isVerified
                    ? VerificationStatus::Verified
                    : VerificationStatus::Unverified,
                'verification_rejected_at' => $verificationRejected
                    ? now()->subDays(2 + ($i % 5))
                    : null,
                'onboarding_completed' => $onboardingCompleted,
                'last_active_at' => $lastActiveAt,
                'account_status' => $accountStatus,
                'active_platform' => $activePlatform,
                'active_platform_at' => $lastActiveAt ?? now()->subDays(7),
                'profile_hidden' => $profileHidden,
                'is_beta' => $isBeta,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];

            if ($accountStatus === AccountStatus::Deleted) {
                $attrs['deleted_at'] = now()->subDays(1 + ($i % 10));
                $attrs['deletion_reason'] = 'درخواست حذف حساب برای تست لوکال';
            }

            $user = User::factory()
                ->withWallet($walletBalance)
                ->withPlatform(Platform::Web, "seed-web-{$i}")
                ->create($attrs);

            if (in_array($activePlatform, [Platform::Telegram, Platform::Bale, Platform::Rubika], true)) {
                UserPlatform::query()->create([
                    'user_id' => $user->id,
                    'platform' => $activePlatform,
                    'external_user_id' => "seed-{$activePlatform->value}-{$i}",
                    'platform_metadata' => [],
                    'linked_at' => $createdAt,
                    'last_seen_at' => $lastActiveAt ?? $createdAt,
                ]);
            }

            // ~60% primary photo
            if ($i % 5 < 3) {
                $faceDetected = $i % 3 !== 0;
                $user->profilePhotos()->create([
                    'storage_path' => "demo/members/{$i}.jpg",
                    'sort_order' => 0,
                    'is_primary' => true,
                    'face_detected' => $faceDetected,
                ]);
                $user->update(['has_face_in_profile' => $faceDetected]);
            } else {
                $user->update(['has_face_in_profile' => false]);
            }

            // Most completed members get tags; every 7th stays tag-less for completeness gaps
            if ($onboardingCompleted && $i % 7 !== 0) {
                $this->assignTagSet($tagAssignments, $user, $i, withBehavior: $i % 4 === 0);
            }

            if (! $onboardingCompleted) {
                $status = $i % 2 === 0
                    ? AiOnboardingSessionStatus::InProgress
                    : AiOnboardingSessionStatus::Abandoned;

                AiOnboardingSession::query()->create([
                    'user_id' => $user->id,
                    'status' => $status,
                    'kind' => AiOnboardingSessionKind::Initial,
                    'messages' => [],
                    'missing_requirements' => ['tags', 'photo'],
                    'created_at' => $createdAt->copy()->addHours(1),
                    'updated_at' => $lastActiveAt ?? $createdAt,
                ]);
            } elseif ($i % 9 === 0) {
                // Completed members who still have a historical completed session
                AiOnboardingSession::query()->create([
                    'user_id' => $user->id,
                    'status' => AiOnboardingSessionStatus::Completed,
                    'kind' => AiOnboardingSessionKind::Initial,
                    'messages' => [],
                    'missing_requirements' => [],
                    'created_at' => $createdAt->copy()->addHours(1),
                    'updated_at' => $createdAt->copy()->addHours(2),
                ]);
            }
        }
    }

    private function genderForIndex(int $i): Gender
    {
        return match ($i % 10) {
            0 => Gender::Other,
            1, 3, 5, 7, 9 => Gender::Female,
            default => Gender::Male,
        };
    }

    private function accountStatusForIndex(int $i): AccountStatus
    {
        return match ($i % 20) {
            0 => AccountStatus::Suspended,
            1 => AccountStatus::Banned,
            2 => AccountStatus::Deleted,
            default => AccountStatus::Active,
        };
    }

    private function activePlatformForIndex(int $i): Platform
    {
        return match ($i % 12) {
            0 => Platform::Telegram,
            1 => Platform::Bale,
            2 => Platform::Rubika,
            default => Platform::Web,
        };
    }

    private function lastActiveAtForIndex(int $i): ?\Carbon\Carbon
    {
        return match ($i % 8) {
            0, 1 => now()->subMinutes(15 + ($i % 40)), // DAU
            2, 3 => now()->subDays(2 + ($i % 4)), // WAU
            4, 5 => now()->subDays(10 + ($i % 15)), // MAU
            6 => now()->subDays(45 + ($i % 20)), // inactive
            default => null,
        };
    }

    private function assignTagSet(
        TagAssignmentService $tagAssignments,
        User $user,
        int $i,
        bool $withBehavior,
    ): void {
        $selfPayloads = $this->pickTagPayloads($i, TagAssignmentType::Self);
        $desiredPayloads = $this->pickTagPayloads($i + 3, TagAssignmentType::Desired);

        if ($selfPayloads !== []) {
            $tagAssignments->assignFromPayloads(
                $user,
                $selfPayloads,
                TagSource::AiOnboarding,
                TagAssignmentType::Self,
            );
        }

        if ($desiredPayloads !== []) {
            $tagAssignments->assignFromPayloads(
                $user,
                $desiredPayloads,
                TagSource::AiOnboarding,
                TagAssignmentType::Desired,
            );
        }

        if ($withBehavior) {
            $behavior = self::TAG_POOL[TagType::Behavior->value];
            $name = $behavior[$i % count($behavior)];
            $tagAssignments->assignFromPayloads(
                $user,
                [[
                    'name' => $name,
                    'type' => TagType::Behavior->value,
                    'assignment_type' => TagAssignmentType::Self->value,
                ]],
                TagSource::BehaviorSynthesis,
                TagAssignmentType::Self,
            );
        }
    }

    /**
     * @return list<array{name: string, type: string, assignment_type: string}>
     */
    private function pickTagPayloads(int $seed, TagAssignmentType $assignment): array
    {
        $payloads = [];
        $types = [
            TagType::Personality,
            TagType::Habits,
            TagType::Lifestyle,
            TagType::Interests,
            TagType::Values,
        ];

        // 2–4 tag types per user
        $typeCount = 2 + ($seed % 3);
        for ($t = 0; $t < $typeCount; $t++) {
            $type = $types[($seed + $t) % count($types)];
            $pool = self::TAG_POOL[$type->value];
            $name = $pool[($seed + $t) % count($pool)];
            $payloads[] = [
                'name' => $name,
                'type' => $type->value,
                'assignment_type' => $assignment->value,
            ];
        }

        return $payloads;
    }
}
