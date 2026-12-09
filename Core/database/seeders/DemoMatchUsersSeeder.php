<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\Platform;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\User;
use App\Services\Tags\TagAssignmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds a small pool of completed members with a primary photo and a spread of
 * Self/Desired tags so the onboarding match-preview step always has real,
 * eligible sample candidates to show — even on a fresh, launch-ready database.
 */
class DemoMatchUsersSeeder extends Seeder
{
    /**
     * Archetypes with Persian adjectival/verbal tags. `self` describes the member;
     * `desired` describes the partner they are looking for.
     *
     * @var list<array{name: string, gender: Gender, self: array<string, list<string>>, desired: array<string, list<string>>}>
     */
    private const ARCHETYPES = [
        [
            'name' => 'سارا محمدی',
            'gender' => Gender::Female,
            'self' => [
                TagType::Personality->value => ['برون‌گرا', 'اهل گفتگو'],
                TagType::Habits->value => ['اهل ورزش', 'سحرخیز'],
                TagType::Interests->value => ['اهل کتاب', 'علاقه‌مند به موسیقی'],
                TagType::Values->value => ['صادق'],
            ],
            'desired' => [
                TagType::Personality->value => ['اهل گفتگو', 'آرام'],
                TagType::Lifestyle->value => ['اهل سفر'],
                TagType::Values->value => ['صادق'],
            ],
        ],
        [
            'name' => 'علی رضایی',
            'gender' => Gender::Male,
            'self' => [
                TagType::Personality->value => ['آرام', 'اهل گفتگو'],
                TagType::Lifestyle->value => ['اهل سفر', 'ماجراجو'],
                TagType::Interests->value => ['علاقه‌مند به موسیقی'],
                TagType::Values->value => ['صادق', 'وفادار'],
            ],
            'desired' => [
                TagType::Personality->value => ['برون‌گرا', 'اهل گفتگو'],
                TagType::Habits->value => ['اهل ورزش'],
                TagType::Values->value => ['صادق'],
            ],
        ],
        [
            'name' => 'نگار کریمی',
            'gender' => Gender::Female,
            'self' => [
                TagType::Personality->value => ['آرام'],
                TagType::Habits->value => ['منظم', 'سحرخیز'],
                TagType::Lifestyle->value => ['خانه‌دوست'],
                TagType::Interests->value => ['اهل کتاب'],
            ],
            'desired' => [
                TagType::Personality->value => ['آرام'],
                TagType::Habits->value => ['منظم'],
                TagType::Values->value => ['وفادار'],
            ],
        ],
        [
            'name' => 'محمد حسینی',
            'gender' => Gender::Male,
            'self' => [
                TagType::Personality->value => ['برون‌گرا', 'شوخ‌طبع'],
                TagType::Habits->value => ['اهل ورزش'],
                TagType::Lifestyle->value => ['اهل سفر', 'ماجراجو'],
                TagType::Interests->value => ['علاقه‌مند به موسیقی'],
            ],
            'desired' => [
                TagType::Personality->value => ['اهل گفتگو', 'شوخ‌طبع'],
                TagType::Lifestyle->value => ['اهل سفر'],
                TagType::Interests->value => ['علاقه‌مند به موسیقی'],
            ],
        ],
        [
            'name' => 'مریم اکبری',
            'gender' => Gender::Female,
            'self' => [
                TagType::Personality->value => ['اهل گفتگو', 'شوخ‌طبع'],
                TagType::Lifestyle->value => ['اهل سفر'],
                TagType::Interests->value => ['علاقه‌مند به موسیقی', 'اهل کتاب'],
                TagType::Values->value => ['وفادار'],
            ],
            'desired' => [
                TagType::Personality->value => ['آرام', 'اهل گفتگو'],
                TagType::Habits->value => ['سحرخیز'],
                TagType::Values->value => ['صادق', 'وفادار'],
            ],
        ],
        [
            'name' => 'رضا قاسمی',
            'gender' => Gender::Male,
            'self' => [
                TagType::Personality->value => ['آرام', 'اهل گفتگو'],
                TagType::Habits->value => ['منظم', 'سحرخیز'],
                TagType::Values->value => ['صادق', 'وفادار'],
            ],
            'desired' => [
                TagType::Personality->value => ['برون‌گرا'],
                TagType::Interests->value => ['اهل کتاب'],
                TagType::Values->value => ['صادق'],
            ],
        ],
    ];

    public function run(TagAssignmentService $tagAssignments): void
    {
        $city = City::query()->orderBy('id')->first();
        if ($city === null) {
            return;
        }

        $password = Hash::make('12345678');

        foreach (self::ARCHETYPES as $index => $archetype) {
            $user = User::factory()
                ->withWallet(50)
                ->withPlatform(Platform::Web, "seed-match-{$index}")
                ->create([
                    'display_name' => $archetype['name'],
                    'email' => "match-demo-{$index}@stage.nahsenas.local",
                    'password' => $password,
                    'gender' => $archetype['gender'],
                    'birth_date' => now()->subYears(24 + $index),
                    'province_id' => $city->province_id,
                    'city_id' => $city->id,
                    'bio' => 'یکی از نمونه‌های پیشنهادی برای آشنایی.',
                    'verification_status' => VerificationStatus::Verified,
                    'onboarding_completed' => true,
                    'last_active_at' => now()->subMinutes(10),
                    'account_status' => AccountStatus::Active,
                    'active_platform' => Platform::Web,
                    'active_platform_at' => now(),
                ]);

            // Primary photo so the match-preview candidate query (which requires one)
            // surfaces this user. The placeholder path is enough for scoring/listing.
            $user->profilePhotos()->create([
                'storage_path' => "demo/match/{$index}.jpg",
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => true,
            ]);
            $user->update(['has_face_in_profile' => true]);

            $this->assignTags($tagAssignments, $user, $archetype['self'], TagAssignmentType::Self);
            $this->assignTags($tagAssignments, $user, $archetype['desired'], TagAssignmentType::Desired);
        }
    }

    /**
     * @param  array<string, list<string>>  $tagsByType
     */
    private function assignTags(
        TagAssignmentService $tagAssignments,
        User $user,
        array $tagsByType,
        TagAssignmentType $assignment,
    ): void {
        $payloads = [];
        foreach ($tagsByType as $type => $names) {
            foreach ($names as $name) {
                $payloads[] = [
                    'name' => $name,
                    'type' => $type,
                    'assignment_type' => $assignment->value,
                ];
            }
        }

        if ($payloads === []) {
            return;
        }

        $tagAssignments->assignFromPayloads($user, $payloads, TagSource::AiOnboarding, $assignment);
    }
}
