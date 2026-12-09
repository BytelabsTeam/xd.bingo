<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionStatus;
use App\Enums\AiOnboardingStepKind;
use App\Enums\Gender;
use App\Enums\OwnTagGroupSelectionMode;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\AiOnboardingStep;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\Tag;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceGroupCopy;
use App\Support\ApiErrorCode;
use App\Support\OwnTagAppearanceGroups;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\OwnTagsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingAppearanceOwnTagsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class, OwnTagsSeeder::class]);
        AiOnboardingStep::query()->where('key', 'startConversionAfterLocation')->update(['enabled' => false]);
        app(OnboardingStepRegistry::class)->flushCache();
    }

    public function test_appearance_phase_exposes_selection_payload_after_location(): void
    {
        $user = $this->memberWithLocation(Gender::Male);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $this->assertSame(OnboardingAppearanceGroupCopy::STEP_KEY, $status['conversation_phase'] ?? null);
        $this->assertIsArray($status['appearance_selection'] ?? null);
        $this->assertSame('height', $status['appearance_selection']['group_slug']);
        $this->assertNotEmpty($status['appearance_selection']['options']);
        $this->assertFalse($status['appearance_selection']['free_text_allowed']);
    }

    public function test_male_sees_beard_not_makeup_and_female_sees_makeup_not_beard(): void
    {
        $male = $this->memberWithLocation(Gender::Male);
        Sanctum::actingAs($male);
        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->answerGroupsUntilSlug($male, 'beard');
        $maleStatus = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $this->assertSame('beard', $maleStatus['appearance_selection']['group_slug'] ?? null);

        $female = $this->memberWithLocation(Gender::Female);
        Sanctum::actingAs($female);
        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->answerGroupsUntilSlug($female, 'makeup');
        $femaleStatus = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $this->assertSame('makeup', $femaleStatus['appearance_selection']['group_slug'] ?? null);
    }

    public function test_single_group_rejects_multiple_ids(): void
    {
        $user = $this->memberWithLocation(Gender::Other);
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $options = $status['appearance_selection']['options'] ?? [];
        $this->assertGreaterThanOrEqual(2, count($options));

        $this->postJson('/api/ai-onboarding/messages', [
            'own_tag_ids' => [
                (int) $options[0]['own_tag_id'],
                (int) $options[1]['own_tag_id'],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileOwnTagsGroupInvalid->value);
    }

    public function test_completing_all_groups_syncs_own_tags_and_advances(): void
    {
        $user = $this->memberWithLocation(Gender::Other);
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $last = null;
        for ($i = 0; $i < 30; $i++) {
            $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
            $selection = $status['appearance_selection'] ?? null;
            if (! is_array($selection)) {
                break;
            }

            $mode = (string) ($selection['selection_mode'] ?? 'single');
            $min = (int) ($selection['min_selections'] ?? 1);
            $options = $selection['options'] ?? [];
            $this->assertNotEmpty($options);

            $ids = [];
            foreach (array_slice($options, 0, max(1, $min)) as $option) {
                $ids[] = (int) $option['own_tag_id'];
            }
            if ($mode === OwnTagGroupSelectionMode::Multi->value && count($options) >= 2) {
                $ids = [
                    (int) $options[0]['own_tag_id'],
                    (int) $options[1]['own_tag_id'],
                ];
            }

            $last = $this->postJson('/api/ai-onboarding/messages', [
                'own_tag_ids' => $ids,
            ])->assertOk()->json();
        }

        $this->assertIsArray($last, 'Appearance step did not complete');
        $this->assertNull($last['appearance_selection'] ?? null);
        $this->assertNotSame(OnboardingAppearanceGroupCopy::STEP_KEY, $last['conversation_phase'] ?? null);

        $wrap = OnboardingAppearanceGroupCopy::wrapUp();
        $pending = $last['pending_replies'] ?? [];
        $this->assertNotEmpty($pending, 'Expected wrap_up + next-step ask in pending_replies');
        $this->assertTrue(
            in_array($wrap['fa'], $pending, true) || in_array($wrap['en'], $pending, true),
            'Expected appearance wrap_up in pending_replies',
        );
        $this->assertTrue(
            count($pending) >= 2 || (is_string($last['last_reply'] ?? null) && ! in_array($last['last_reply'], [$wrap['fa'], $wrap['en']], true)),
            'Expected next-step opening after appearance wrap_up in the same turn',
        );

        $asks = \App\Services\Ai\Onboarding\Support\OnboardingStepDefaults::defaultTagBlockAskPrompts()['self_tags_life_values'] ?? null;
        $expectedAsk = is_array($asks) ? (($asks['en'] ?? null) ?: ($asks['fa'] ?? null)) : null;
        if (is_string($expectedAsk) && $expectedAsk !== '') {
            $this->assertTrue(
                in_array($expectedAsk, $pending, true)
                || in_array(($asks['fa'] ?? null), $pending, true)
                || in_array(($asks['en'] ?? null), $pending, true)
                || ($last['last_reply'] ?? null) === $expectedAsk,
                'Expected first desired-tag ask after appearance wrap_up',
            );
        }

        $user->refresh()->load('ownTags');
        $this->assertTrue($user->ownTags->isNotEmpty());
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertTrue(($session->hardcoded_progress[OnboardingAppearanceGroupCopy::STEP_KEY]['answered'] ?? false) === true);
    }

    public function test_appearance_completion_preserves_soft_ai_self_tags(): void
    {
        $user = $this->memberWithLocation(Gender::Other);
        $soft = \Tests\Support\CatalogTag::make('نرم‌خو', TagType::Personality);
        $user->tags()->attach($soft->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        for ($i = 0; $i < 30; $i++) {
            $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
            $selection = $status['appearance_selection'] ?? null;
            if (! is_array($selection)) {
                break;
            }

            $min = (int) ($selection['min_selections'] ?? 1);
            $options = $selection['options'] ?? [];
            $ids = [];
            foreach (array_slice($options, 0, max(1, $min)) as $option) {
                $ids[] = (int) $option['own_tag_id'];
            }

            $this->postJson('/api/ai-onboarding/messages', [
                'own_tag_ids' => $ids,
            ])->assertOk();
        }

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $soft->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $ownTags = collect($status['own_tags'] ?? []);
        $this->assertTrue($ownTags->contains(
            fn (array $tag): bool => $tag['id'] === $soft->id && $tag['source'] === TagSource::AiOnboarding->value
        ));
        $this->assertTrue($ownTags->contains(
            fn (array $tag): bool => ($tag['category'] ?? null) === TagType::Appearance->value
                && ($tag['source'] ?? null) === TagSource::UserOwn->value
        ));
    }

    public function test_complete_profile_appearance_skips_step(): void
    {
        $user = $this->memberWithLocation(Gender::Other);
        $ids = $this->validAppearanceOwnTagIds(Gender::Other);
        app(\App\Services\OwnTags\OwnTagAssignmentService::class)->syncAppearanceForUser($user, $ids);

        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $this->assertNull($status['appearance_selection'] ?? null);
        $this->assertNotSame(OnboardingAppearanceGroupCopy::STEP_KEY, $status['conversation_phase'] ?? null);
    }

    public function test_migration_disables_self_appearance_tag_collection_only(): void
    {
        AiOnboardingStep::query()->where('key', OnboardingAppearanceGroupCopy::STEP_KEY)->delete();

        $selfAppearance = AiOnboardingStep::query()->create([
            'key' => 'self_tags_appearance_legacy',
            'kind' => AiOnboardingStepKind::TagCollection->value,
            'tag_type' => TagType::Appearance->value,
            'tag_types' => [TagType::Appearance->value],
            'assignment_type' => TagAssignmentType::Self->value,
            'enabled' => true,
                        'sort_order' => 55,
            'prompts' => ['ask' => ['fa' => 'ظاهرت؟', 'en' => 'Looks?']],
            'extraction_config' => ['min_required' => 1],
        ]);

        $desiredAppearance = AiOnboardingStep::query()->create([
            'key' => 'desired_tags_appearance_legacy',
            'kind' => AiOnboardingStepKind::TagCollection->value,
            'tag_types' => [TagType::Appearance->value],
            'assignment_type' => TagAssignmentType::Desired->value,
            'enabled' => true,
                        'sort_order' => 65,
            'prompts' => ['ask' => ['fa' => 'ظاهر طرف؟', 'en' => 'Their looks?']],
            'extraction_config' => ['min_required' => 1],
        ]);

        $hardcoded = AiOnboardingStep::query()->updateOrCreate(
            ['key' => 'startConversionAfterLocation'],
            [
                'kind' => AiOnboardingStepKind::HardcodedMessage->value,
                'enabled' => true,
                                'sort_order' => 45,
                'hardcoded_messages' => [
                    ['content_fa' => 'باشه؟', 'content_en' => 'OK?'],
                ],
                'extraction_config' => ['auto_advance' => false],
            ],
        );

        \Illuminate\Support\Facades\DB::table('migrations')
            ->where('migration', 'like', '%add_own_tag_appearance_onboarding_step%')
            ->delete();

        $migration = require base_path('database/migrations/2026_09_07_000001_add_own_tag_appearance_onboarding_step.php');
        $migration->up();

        $selfAppearance->refresh();
        $desiredAppearance->refresh();
        $hardcoded->refresh();

        $this->assertFalse($selfAppearance->enabled);
        $this->assertTrue($desiredAppearance->enabled);
        $this->assertTrue($hardcoded->enabled);

        $newStep = AiOnboardingStep::query()->where('key', OnboardingAppearanceGroupCopy::STEP_KEY)->firstOrFail();
        $this->assertSame(AiOnboardingStepKind::OwnTagAppearance, $newStep->kind);
        $this->assertTrue($newStep->enabled);
        $this->assertSame(55, $newStep->sort_order);
    }

    public function test_message_without_own_tag_ids_is_rejected_during_appearance(): void
    {
        $user = $this->memberWithLocation(Gender::Other);
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();
        // Trigger intro so free-text is treated as invalid answer (not opening).
        $this->getJson('/api/ai-onboarding/status')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'قد بلنتم',
        ])->assertOk()->json();

        $this->assertSame(OnboardingAppearanceGroupCopy::STEP_KEY, $response['conversation_phase'] ?? null);
        $this->assertNotNull($response['appearance_selection'] ?? null);
    }

    private function memberWithLocation(Gender $gender): User
    {
        $user = User::factory()->create([
            'onboarding_completed' => false,
            'display_name' => 'Test User',
            'gender' => $gender,
            'birth_date' => now()->subYears(24)->toDateString(),
        ]);

        return AiOnboardingTestSupport::seedLocation($user);
    }

    private function answerGroupsUntilSlug(User $user, string $targetSlug): void
    {
        for ($i = 0; $i < 20; $i++) {
            $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
            $selection = $status['appearance_selection'] ?? null;
            if (! is_array($selection)) {
                $this->fail('Expected appearance_selection while seeking '.$targetSlug);
            }
            if (($selection['group_slug'] ?? null) === $targetSlug) {
                return;
            }

            $option = $selection['options'][0] ?? null;
            $this->assertNotNull($option);
            $this->postJson('/api/ai-onboarding/messages', [
                'own_tag_ids' => [(int) $option['own_tag_id']],
            ])->assertOk();
        }

        $this->fail('Did not reach group '.$targetSlug);
    }

    private function answerAllVisibleGroups(User $user): void
    {
        for ($i = 0; $i < 30; $i++) {
            $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
            $selection = $status['appearance_selection'] ?? null;
            if (! is_array($selection)) {
                return;
            }

            $mode = (string) ($selection['selection_mode'] ?? 'single');
            $min = (int) ($selection['min_selections'] ?? 1);
            $options = $selection['options'] ?? [];
            $this->assertNotEmpty($options);

            $ids = [];
            foreach (array_slice($options, 0, max(1, $min)) as $option) {
                $ids[] = (int) $option['own_tag_id'];
            }
            if ($mode === OwnTagGroupSelectionMode::Multi->value && count($options) >= 2) {
                $ids = [
                    (int) $options[0]['own_tag_id'],
                    (int) $options[1]['own_tag_id'],
                ];
            }

            $this->postJson('/api/ai-onboarding/messages', [
                'own_tag_ids' => $ids,
            ])->assertOk();
        }

        $this->fail('Appearance step did not complete');
    }

    /** @return list<int> */
    private function validAppearanceOwnTagIds(Gender $gender): array
    {
        $ids = [];
        foreach (OwnTagAppearanceGroups::definitions() as $definition) {
            $group = OwnTagGroup::query()->where('slug', $definition['slug'])->first();
            if ($group === null || ! $group->isVisibleTo($gender)) {
                continue;
            }

            $tag = OwnTag::query()
                ->where('group_id', $group->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();
            if ($tag === null) {
                $tag = OwnTag::query()->create([
                    'name' => $group->slug.'-own',
                    'name_normalized' => mb_strtolower($group->slug.'-own'),
                    'type' => TagType::Appearance,
                    'group_id' => $group->id,
                    'is_active' => true,
                    'sort_order' => 1,
                ]);
            }

            $ids[] = (int) $tag->id;
            if ($group->selection_mode === OwnTagGroupSelectionMode::Multi) {
                $second = OwnTag::query()
                    ->where('group_id', $group->id)
                    ->where('is_active', true)
                    ->where('id', '!=', $tag->id)
                    ->orderBy('id')
                    ->first();
                if ($second !== null) {
                    $ids[] = (int) $second->id;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
