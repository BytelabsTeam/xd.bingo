<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;
use App\Services\Matching\TagMatchService;
use Database\Seeders\ProductSettingsSeeder;
use Database\Seeders\RandomMatchPricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class RandomMatchTagFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, RandomMatchPricingSeeder::class]);
    }

    public function test_tag_filter_is_priced_on_join(): void
    {
        $tag = Tag::query()->create([
            'name' => 'Outgoing',
            'name_normalized' => 'outgoing',
            'type' => TagType::Personality,
        ]);

        $user = AiOnboardingTestSupport::fulfillRequirements(User::factory()->create([
            'gender' => Gender::Male,
            'birth_date' => now()->subYears(25),
        ]));
        $user->update(['onboarding_completed' => true]);

        

        Sanctum::actingAs($user);

        $this->postJson('/api/random-match/join', [
            'desired_tag_ids' => [$tag->id],
        ])->assertOk()
            ->assertJsonPath('total_charged', 0);

        $this->assertDatabaseHas('random_match_queue_entries', [
            'user_id' => $user->id,
        ]);
    }

    public function test_tag_overlap_threshold(): void
    {
        $seeker = User::factory()->create();
        $partner = User::factory()->create();

        $t1 = Tag::query()->create(['name' => 'A', 'name_normalized' => 'a', 'type' => TagType::Personality]);
        $t2 = Tag::query()->create(['name' => 'B', 'name_normalized' => 'b', 'type' => TagType::Personality]);
        $t3 = Tag::query()->create(['name' => 'C', 'name_normalized' => 'c', 'type' => TagType::Personality]);
        $t4 = Tag::query()->create(['name' => 'D', 'name_normalized' => 'd', 'type' => TagType::Personality]);
        $t5 = Tag::query()->create(['name' => 'E', 'name_normalized' => 'e', 'type' => TagType::Personality]);

        $partner->tags()->attach($t1->id, ['assignment_type' => TagAssignmentType::Self->value]);
        $partner->tags()->attach($t2->id, ['assignment_type' => TagAssignmentType::Self->value]);
        $partner->tags()->attach($t3->id, ['assignment_type' => TagAssignmentType::Self->value]);

        $service = app(TagMatchService::class);

        $this->assertTrue($service->partnerMatchesDesired($seeker, $partner, [$t1->id, $t2->id, $t3->id]));
        $this->assertFalse($service->partnerMatchesDesired($seeker, $partner, [$t1->id, $t2->id, $t3->id, $t4->id, $t5->id]));
    }
}
