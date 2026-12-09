<?php

namespace Tests\Concerns;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareCategoryCode;
use App\Enums\TruthOrDareMode;
use App\Models\ChatSession;
use App\Models\ProductSetting;
use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

trait TruthOrDareTestHelpers
{
    protected function seedTruthOrDareBasics(): void
    {
        $this->seed([
            \Database\Seeders\ProductSettingsSeeder::class,
            \Database\Seeders\TruthOrDareCategoriesSeeder::class,
        ]);
    }

    protected function setGamePrice(ProductSettingKey $key, int $coins): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => $key->value],
            ['value' => ['v' => $coins], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession}
     */
    protected function directChatPair(
        int $balanceA = 100,
        int $balanceB = 0,
        ?ChatProductLine $productLine = null,
    ): array {
        $productLine ??= ChatProductLine::DirectChat;

        $userA = User::factory()->create(['display_name' => 'Alice']);
        $userB = User::factory()->create(['display_name' => 'Bob']);
        
        

        $session = ChatSession::query()->create([
            'product_line' => $productLine,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => min($userA->id, $userB->id),
            'member_two_id' => max($userA->id, $userB->id),
            'started_at' => now(),
        ]);

        return [$userA, $userB, $session];
    }

    protected function seedQuestion(
        TruthOrDareCategoryCode $code,
        string $en,
        string $fa,
        bool $active = true,
    ): TruthOrDareQuestion {
        $category = TruthOrDareQuestionCategory::query()
            ->where('code', $code)
            ->firstOrFail();

        return TruthOrDareQuestion::query()->create([
            'category_id' => $category->id,
            'content_en' => $en,
            'content_fa' => $fa,
            'is_active' => $active,
        ]);
    }

    protected function startModeratorGame(User $user, ChatSession $session): array
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertOk()->json('data');
    }

    protected function startUsersAskGame(User $user, ChatSession $session): array
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::UsersAskEachOther->value,
        ])->assertOk()->json('data');
    }

    protected function gameAction(User $user, ChatSession $session, string $action, array $extra = []): array
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", array_merge([
            'action' => $action,
        ], $extra))->assertOk()->json('data');
    }

    protected function activeGame(User $user, ChatSession $session): ?array
    {
        Sanctum::actingAs($user);

        return $this->getJson("/api/chat/sessions/{$session->id}/games/active")
            ->assertOk()
            ->json('data');
    }
}
