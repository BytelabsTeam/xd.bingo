<?php

namespace Tests\Concerns;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\ProductSettingKey;
use App\Models\ChatSession;
use App\Models\ProductSetting;
use App\Models\QuizBattleCategory;
use App\Models\QuizBattleQuestion;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Database\Seeders\QuizBattleCategoriesSeeder;
use Database\Seeders\QuizBattleQuestionsSeeder;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

trait QuizBattleTestHelpers
{
    protected function seedQuizBattleBasics(): void
    {
        $this->seed([
            ProductSettingsSeeder::class,
            QuizBattleCategoriesSeeder::class,
            QuizBattleQuestionsSeeder::class,
        ]);
    }

    protected function setQuizPrice(ProductSettingKey $key, int|array $value): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => $key->value],
            ['value' => ['v' => $value], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession}
     */
    protected function quizChatPair(
        Gender $genderA = Gender::Male,
        Gender $genderB = Gender::Female,
        ChatProductLine $productLine = ChatProductLine::DirectChat,
        int $balanceA = 100,
        int $balanceB = 100,
    ): array {
        $userA = User::factory()->create([
            'display_name' => 'PlayerA',
            'gender' => $genderA,
        ]);
        $userB = User::factory()->create([
            'display_name' => 'PlayerB',
            'gender' => $genderB,
        ]);
        
        

        $one = min($userA->id, $userB->id);
        $two = max($userA->id, $userB->id);
        $session = ChatSession::query()->create([
            'product_line' => $productLine,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $one,
            'member_two_id' => $two,
            'direct_chat_pair_key' => $one.':'.$two,
            'started_at' => now(),
        ]);

        return [$userA, $userB, $session];
    }

    protected function startQuizBattle(User $user, ChatSession $session): array
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/chat/sessions/{$session->id}/games/quiz-battle/start")
            ->assertOk()
            ->json('data');
    }

    /** @param  array<string, mixed>  $extra */
    protected function quizAction(User $user, ChatSession $session, string $action, array $extra = []): array
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/chat/sessions/{$session->id}/games/quiz-battle/action", [
            'action' => $action,
            ...$extra,
        ])->assertOk()->json('data');
    }

    protected function ensureCategoryHasQuestions(string $slug, int $count = 3): QuizBattleCategory
    {
        $category = QuizBattleCategory::query()->where('slug', $slug)->firstOrFail();
        $existing = QuizBattleQuestion::query()->where('category_id', $category->id)->where('is_active', true)->count();
        for ($i = $existing; $i < $count; $i++) {
            QuizBattleQuestion::query()->create([
                'category_id' => $category->id,
                'prompt_fa' => "سوال تست {$slug} {$i}",
                'options' => ['a' => '۱', 'b' => '۲', 'c' => '۳', 'd' => '۴'],
                'correct_option_key' => 'a',
                'is_active' => true,
            ]);
        }

        return $category;
    }
}
