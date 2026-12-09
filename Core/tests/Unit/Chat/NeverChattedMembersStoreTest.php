<?php

namespace Tests\Unit\Chat;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\NeverChattedMembersStore;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class NeverChattedMembersStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_key_means_all_have_chat(): void
    {
        Cache::forget(NeverChattedMembersStore::KEY);

        $flags = app(NeverChattedMembersStore::class)->forUserIds([10, 20]);

        $this->assertSame([10 => true, 20 => true], $flags);
    }

    public function test_rebuild_includes_onboarded_members_without_sessions(): void
    {
        $never = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $withChat = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $partner = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        User::factory()->create([
            'onboarding_completed' => false,
            'account_status' => AccountStatus::Active,
        ]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::Support,
            'status' => ChatSessionStatus::Searching,
            'member_one_id' => $withChat->id,
            'member_two_id' => $partner->id,
        ]);

        $store = app(NeverChattedMembersStore::class);
        $count = $store->rebuild();

        $this->assertGreaterThanOrEqual(1, $count);

        $flags = $store->forUserIds([$never->id, $withChat->id]);
        $this->assertFalse($flags[$never->id]);
        $this->assertTrue($flags[$withChat->id]);
    }

    public function test_artisan_rebuild_command_writes_set(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
        ]);

        Artisan::call('chat:rebuild-never-chatted');

        $this->assertFalse(app(NeverChattedMembersStore::class)->forUserIds([$user->id])[$user->id]);
    }

    public function test_scheduled_rebuild_only_at_five_am_tehran(): void
    {
        $store = app(NeverChattedMembersStore::class);

        Carbon::setTestNow(Carbon::parse('2026-07-27 04:59:00', 'Asia/Tehran'));
        $this->assertNull($store->runScheduledRebuild());

        Carbon::setTestNow(Carbon::parse('2026-07-27 05:00:00', 'Asia/Tehran'));
        $this->assertNotNull($store->runScheduledRebuild());

        // Same minute / day lock prevents a second run.
        $this->assertNull($store->runScheduledRebuild());

        Carbon::setTestNow();
    }

    public function test_remember_and_forget(): void
    {
        $store = app(NeverChattedMembersStore::class);
        $store->rebuild();

        $store->remember(99);
        $this->assertFalse($store->forUserIds([99])[99]);

        $store->forget(99);
        $this->assertTrue($store->forUserIds([99])[99]);
    }
}
