<?php

namespace Tests\Feature;

use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\MatchPreference;
use App\Enums\RandomMatchQueueStatus;
use App\Models\RandomMatchQueueEntry;
use App\Models\User;
use App\Services\Matching\RandomMatcher;
use Database\Seeders\RandomMatchPricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RandomMatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_matcher_pairs_users_with_compatible_age_filters(): void
    {
        $this->seed(RandomMatchPricingSeeder::class);

        $userA = User::factory()->create([
            'gender' => Gender::Male,
            'birth_date' => now()->subYears(25),
        ]);
        $userB = User::factory()->create([
            'gender' => Gender::Female,
            'birth_date' => now()->subYears(24),
        ]);

        foreach ([$userA, $userB] as $user) {
            
        }

        RandomMatchQueueEntry::query()->create([
            'user_id' => $userA->id,
            'status' => RandomMatchQueueStatus::Searching,
            'match_preference' => MatchPreference::Anyone,
            'age_min' => 20,
            'age_max' => 30,
            'joined_at' => now()->subMinute(),
            'last_ping_at' => now()->subMinute(),
        ]);

        RandomMatchQueueEntry::query()->create([
            'user_id' => $userB->id,
            'status' => RandomMatchQueueStatus::Searching,
            'match_preference' => MatchPreference::Anyone,
            'age_min' => 20,
            'age_max' => 30,
            'joined_at' => now(),
            'last_ping_at' => now(),
        ]);

        app(RandomMatcher::class)->process();

        $this->assertDatabaseHas('chat_sessions', [
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'status' => ChatSessionStatus::Active->value,
        ]);
    }

    public function test_matcher_pairs_opposite_gender_when_no_filters(): void
    {
        $this->seed(RandomMatchPricingSeeder::class);

        $userA = User::factory()->create(['gender' => Gender::Male]);
        $userB = User::factory()->create(['gender' => Gender::Female]);

        foreach ([$userA, $userB] as $user) {
            
        }

        foreach ([$userA, $userB] as $user) {
            RandomMatchQueueEntry::query()->create([
                'user_id' => $user->id,
                'status' => RandomMatchQueueStatus::Searching,
                'match_preference' => null,
                'joined_at' => now(),
                'last_ping_at' => now(),
            ]);
        }

        app(RandomMatcher::class)->process();

        $this->assertDatabaseHas('chat_sessions', [
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'status' => ChatSessionStatus::Active->value,
        ]);
    }

    public function test_matcher_does_not_pair_same_gender_when_no_filters(): void
    {
        $this->seed(RandomMatchPricingSeeder::class);

        $userA = User::factory()->create(['gender' => Gender::Male]);
        $userB = User::factory()->create(['gender' => Gender::Male]);

        foreach ([$userA, $userB] as $user) {
            
            RandomMatchQueueEntry::query()->create([
                'user_id' => $user->id,
                'status' => RandomMatchQueueStatus::Searching,
                'match_preference' => null,
                'joined_at' => now(),
                'last_ping_at' => now(),
            ]);
        }

        app(RandomMatcher::class)->process();

        $this->assertDatabaseMissing('chat_sessions', [
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
        ]);
    }

    public function test_matcher_pairs_same_gender_when_match_preference_is_anyone(): void
    {
        $this->seed(RandomMatchPricingSeeder::class);

        $userA = User::factory()->create(['gender' => Gender::Male]);
        $userB = User::factory()->create(['gender' => Gender::Male]);

        foreach ([$userA, $userB] as $user) {
            
            RandomMatchQueueEntry::query()->create([
                'user_id' => $user->id,
                'status' => RandomMatchQueueStatus::Searching,
                'match_preference' => MatchPreference::Anyone,
                'joined_at' => now(),
                'last_ping_at' => now(),
            ]);
        }

        app(RandomMatcher::class)->process();

        $this->assertDatabaseHas('chat_sessions', [
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'status' => ChatSessionStatus::Active->value,
        ]);
    }
}
