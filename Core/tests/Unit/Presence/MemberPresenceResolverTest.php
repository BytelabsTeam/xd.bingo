<?php

namespace Tests\Unit\Presence;

use App\Enums\LastSeenBucket;
use App\Enums\OnlineStatusVisibility;
use App\Models\User;
use App\Services\Presence\MemberPresenceResolver;
use App\Services\Presence\UserPresenceRegistry;
use App\Services\Settings\MemberPreferencesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MemberPresenceResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_everybody_sees_online_and_last_seen(): void
    {
        Cache::flush();

        $subject = User::factory()->create([
            'last_active_at' => now()->subHours(2),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);
        $viewer = User::factory()->create();

        app(UserPresenceRegistry::class)->markOnline($subject->id);

        $resolved = app(MemberPresenceResolver::class)->resolve($subject, $viewer);

        $this->assertSame(OnlineStatusVisibility::Everybody->value, $resolved['visibility']);
        $this->assertTrue($resolved['is_online']);
        $this->assertNull($resolved['last_seen_at']);
        $this->assertNull($resolved['last_seen_bucket']);
        $this->assertNotNull($resolved['online_expires_at']);
    }

    public function test_everybody_offline_exposes_last_seen_timestamp(): void
    {
        Cache::flush();

        $lastActive = now()->subHours(3);
        $subject = User::factory()->create([
            'last_active_at' => $lastActive,
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Everybody->value],
        ]);
        $viewer = User::factory()->create();

        $resolved = app(MemberPresenceResolver::class)->resolve($subject, $viewer);

        $this->assertFalse($resolved['is_online']);
        $this->assertSame($lastActive->toIso8601String(), $resolved['last_seen_at']);
        $this->assertNull($resolved['last_seen_bucket']);
    }

    public function test_nobody_never_exposes_online_or_exact_last_seen(): void
    {
        Cache::flush();

        $subject = User::factory()->create([
            'last_active_at' => now()->subHours(1),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Nobody->value],
        ]);
        $viewer = User::factory()->create();

        app(UserPresenceRegistry::class)->markOnline($subject->id);

        $resolved = app(MemberPresenceResolver::class)->resolve($subject, $viewer);

        $this->assertSame(OnlineStatusVisibility::Nobody->value, $resolved['visibility']);
        $this->assertFalse($resolved['is_online']);
        $this->assertNull($resolved['last_seen_at']);
        $this->assertSame(LastSeenBucket::Recently->value, $resolved['last_seen_bucket']);
    }

    public function test_nobody_fuzzy_buckets(): void
    {
        Cache::flush();

        $subjectWeek = User::factory()->create([
            'last_active_at' => now()->subDays(8),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Nobody->value],
        ]);
        $subjectLong = User::factory()->create([
            'last_active_at' => now()->subDays(20),
            'member_preferences' => ['online_status_visibility' => OnlineStatusVisibility::Nobody->value],
        ]);

        $resolver = app(MemberPresenceResolver::class);

        $weekResolved = $resolver->resolve($subjectWeek);
        $longResolved = $resolver->resolve($subjectLong);

        $this->assertSame(LastSeenBucket::WeekAgo->value, $weekResolved['last_seen_bucket']);
        $this->assertSame(LastSeenBucket::LongAgo->value, $longResolved['last_seen_bucket']);
    }

    public function test_default_visibility_is_everybody(): void
    {
        $user = User::factory()->create(['member_preferences' => null]);

        $this->assertSame(
            OnlineStatusVisibility::Everybody,
            app(MemberPreferencesService::class)->onlineStatusVisibility($user),
        );
    }
}
