<?php

namespace Tests\Feature\Database;

use App\Enums\MatchPreference;
use App\Enums\RandomMatchQueueStatus;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\RandomMatchQueueEntry;
use App\Models\User;
use App\Services\Tags\UnifyTagsCatalogMigrator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UnifyTagsCatalogMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_promotes_ai_only_reuses_name_collisions_copies_assignments_and_remaps_queue(): void
    {
        $user = User::factory()->create();
        $this->rebuildPreUnifySchema();

        $now = now();

        DB::table('tags')->insert([
            [
                'id' => 900,
                'name' => 'ورزشی',
                'name_normalized' => 'ورزشی',
                'type' => TagType::Lifestyle->value,
                'translations' => json_encode(['en' => 'sporty']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 110,
                'name' => 'دوستان',
                'name_normalized' => 'دوستان',
                'type' => TagType::Personality->value,
                'translations' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 6000,
                'name' => 'مهربان',
                'name_normalized' => 'مهربان',
                'type' => TagType::Personality->value,
                'translations' => json_encode(['en' => 'kind']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 5001,
                'name' => 'شب‌زنده‌دار',
                'name_normalized' => 'شب‌زنده‌دار',
                'type' => TagType::Habits->value,
                'translations' => json_encode(['en' => 'night owl']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('own_tags')->insert([
            [
                'id' => 10,
                'name' => 'ورزشی',
                'name_normalized' => 'ورزشی',
                'category' => TagType::Lifestyle->value,
                'tag_id' => 900,
                'group_id' => null,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 20,
                'name' => 'مهربان',
                'name_normalized' => 'مهربان',
                'category' => TagType::Personality->value,
                'tag_id' => 110,
                'group_id' => null,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('own_tag_user')->insert([
            'user_id' => $user->id,
            'own_tag_id' => 10,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tag_user')->insert([
            [
                'user_id' => $user->id,
                'tag_id' => 900,
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::UserOwn->value,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'user_id' => $user->id,
                'tag_id' => 900,
                'assignment_type' => TagAssignmentType::Desired->value,
                'source' => TagSource::AiOnboarding->value,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'user_id' => $user->id,
                'tag_id' => 5001,
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::AiOnboarding->value,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'user_id' => $user->id,
                'tag_id' => 6000,
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::AiOnboarding->value,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $queue = RandomMatchQueueEntry::query()->create([
            'user_id' => $user->id,
            'status' => RandomMatchQueueStatus::Searching,
            'match_preference' => MatchPreference::Anyone,
            'desired_tag_ids' => [900, 5001],
            'joined_at' => $now,
            'last_ping_at' => $now,
        ]);

        (new UnifyTagsCatalogMigrator)->run();

        $this->assertFalse(Schema::hasTable('own_tags'));
        $this->assertTrue(Schema::hasTable('tags'));
        $this->assertTrue(Schema::hasColumn('tags', 'is_active'));
        $this->assertTrue(Schema::hasColumn('tag_user', 'assignment_type'));
        $this->assertFalse(Schema::hasColumn('tags', 'tag_id'));

        $this->assertDatabaseHas('tags', [
            'id' => 10,
            'name' => 'ورزشی',
            'type' => TagType::Lifestyle->value,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('tags', [
            'id' => 20,
            'name' => 'مهربان',
            'type' => TagType::Personality->value,
            'is_active' => true,
        ]);

        $promoted = DB::table('tags')->where('name', 'شب‌زنده‌دار')->first();
        $this->assertNotNull($promoted);
        $this->assertFalse((bool) $promoted->is_active);
        $this->assertSame(TagType::Habits->value, $promoted->type);

        $this->assertFalse(DB::table('tags')->where('id', 900)->exists());
        $this->assertFalse(DB::table('tags')->where('id', 5001)->exists());
        $this->assertFalse(DB::table('tags')->where('id', 6000)->exists());

        $this->assertTrue(
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('tag_id', 10)
                ->where('assignment_type', TagAssignmentType::Self->value)
                ->exists(),
        );
        $this->assertTrue(
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('tag_id', 10)
                ->where('assignment_type', TagAssignmentType::Desired->value)
                ->exists(),
        );
        $this->assertTrue(
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('tag_id', $promoted->id)
                ->where('assignment_type', TagAssignmentType::Self->value)
                ->exists(),
        );
        $this->assertTrue(
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('tag_id', 20)
                ->where('assignment_type', TagAssignmentType::Self->value)
                ->exists(),
        );

        $orphan = DB::table('tag_user')->whereNotIn('tag_id', [10, 20, $promoted->id])->count();
        $this->assertSame(0, $orphan);

        $raw = DB::table('random_match_queue_entries')->where('id', $queue->id)->value('desired_tag_ids');
        $ids = is_string($raw) ? json_decode($raw, true) : $raw;
        $this->assertEqualsCanonicalizing([10, (int) $promoted->id], $ids);
    }

    public function test_resumes_after_partial_promote_with_legacy_unique_still_present(): void
    {
        $user = User::factory()->create();
        $this->rebuildPreUnifySchema();
        $now = now();

        DB::table('tags')->insert([
            'id' => 900,
            'name' => 'ورزشی',
            'name_normalized' => 'ورزشی',
            'type' => TagType::Lifestyle->value,
            'translations' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('own_tags')->insert([
            'id' => 295,
            'name' => 'ورزشی',
            'name_normalized' => 'ورزشی',
            'category' => TagType::Lifestyle->value,
            'tag_id' => 900,
            'group_id' => null,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Simulate failed production run: columns added, old unique still present,
        // Self pick already in own_tag_user, Desired still only in legacy tag_user.
        Schema::table('own_tags', function (Blueprint $table): void {
            $table->json('translations')->nullable();
        });
        Schema::table('own_tag_user', function (Blueprint $table): void {
            $table->string('assignment_type', 32)->default(TagAssignmentType::Self->value);
            $table->string('source', 32)->nullable();
        });

        DB::table('own_tag_user')->insert([
            'user_id' => $user->id,
            'own_tag_id' => 295,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tag_user')->insert([
            [
                'user_id' => $user->id,
                'tag_id' => 900,
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::UserOwn->value,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'user_id' => $user->id,
                'tag_id' => 900,
                'assignment_type' => TagAssignmentType::Desired->value,
                'source' => TagSource::AiOnboarding->value,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        (new UnifyTagsCatalogMigrator)->run();

        $this->assertTrue(
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('tag_id', 295)
                ->where('assignment_type', TagAssignmentType::Self->value)
                ->exists(),
        );
        $this->assertTrue(
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('tag_id', 295)
                ->where('assignment_type', TagAssignmentType::Desired->value)
                ->exists(),
        );
    }

    private function rebuildPreUnifySchema(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('tag_user');
        Schema::dropIfExists('own_tag_user');
        Schema::dropIfExists('own_tags');
        Schema::dropIfExists('tags');

        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('name_normalized');
            $table->string('type', 32);
            $table->json('translations')->nullable();
            $table->timestamps();
        });

        Schema::create('own_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('name_normalized');
            $table->string('category', 32);
            $table->unsignedBigInteger('tag_id');
            $table->unsignedBigInteger('group_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['category', 'name_normalized']);
            $table->index(['is_active', 'category', 'sort_order']);
        });

        Schema::create('tag_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('tag_id');
            $table->string('assignment_type', 32);
            $table->string('source', 32)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'tag_id', 'assignment_type']);
        });

        Schema::create('own_tag_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('own_tag_id');
            $table->timestamps();
            $table->unique(['user_id', 'own_tag_id']);
        });

        Schema::enableForeignKeyConstraints();
    }
}
