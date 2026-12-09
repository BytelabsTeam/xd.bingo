<?php

namespace Tests\Feature\Profile;

use App\Enums\Drinking;
use App\Enums\Education;
use App\Enums\Exercise;
use App\Enums\OwnTagGroupSelectionMode;
use App\Enums\Smoking;
use App\Enums\TagType;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Account\AccountMeResponseCache;
use App\Services\Miniapp\MiniappBootstrapResponseCache;
use App\Services\Profile\ProfileResponseCache;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\CatalogTag;
use Tests\TestCase;

class ProfileCompletionBackfillCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        OwnTagGroup::query()->update(['is_required' => false]);
        Cache::flush();
    }

    public function test_backfill_completion_marks_eligible_users_without_reward(): void
    {
        $eligible = User::factory()->withWallet(0)->create([
            'is_admin' => false,
            'height' => 180,
            'bio' => 'Eligible bio',
            'profile_completed' => false,
            'profile_completion_version' => null,
        ]);
        $this->fulfillV2AsideFromFlag($eligible);

        $missingHeight = User::factory()->withWallet(0)->create([
            'is_admin' => false,
            'height' => null,
            'bio' => 'Missing height',
            'profile_completed' => false,
        ]);
        $this->fulfillV2AsideFromFlag($missingHeight, withHeight: false);

        $this->artisan('profile:backfill-completion')
            ->assertSuccessful();

        $eligible->refresh();
        $this->assertTrue($eligible->profile_completed);
        $this->assertSame(2, $eligible->profile_completion_version);

        $missingHeight->refresh();
        $this->assertFalse($missingHeight->profile_completed);
    }

    public function test_invalidate_completion_clears_flag_when_version_behind(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'profile_completed' => true,
            'profile_completion_version' => 1,
        ]);

        config(['nahsenas.profile_completion.current_version' => 2]);

        $this->artisan('profile:invalidate-completion')
            ->assertSuccessful();

        $this->assertFalse($user->fresh()->profile_completed);
    }

    public function test_flush_read_model_caches_forgets_keys(): void
    {
        $user = User::factory()->create();
        $userId = (int) $user->id;

        app(AccountMeResponseCache::class)->put($userId, ['id' => $userId, 'display_name' => 'x']);
        app(ProfileResponseCache::class)->putOwn($userId, ['id' => $userId]);
        app(MiniappBootstrapResponseCache::class)->put($userId, ['profile' => ['id' => $userId]]);

        $this->assertNotNull(app(AccountMeResponseCache::class)->get($userId));
        $this->assertNotNull(app(ProfileResponseCache::class)->getOwn($userId));
        $this->assertNotNull(app(MiniappBootstrapResponseCache::class)->get($userId));

        $this->artisan('profile:flush-read-model-caches')
            ->assertSuccessful();

        $this->assertNull(app(AccountMeResponseCache::class)->get($userId));
        $this->assertNull(app(ProfileResponseCache::class)->getOwn($userId));
        $this->assertNull(app(MiniappBootstrapResponseCache::class)->get($userId));
    }

    private function fulfillV2AsideFromFlag(User $user, bool $withHeight = true): void
    {
        if ($withHeight && $user->height === null) {
            $user->update(['height' => 180]);
        }

        if ($user->bio === null || trim((string) $user->bio) === '') {
            $user->update(['bio' => 'Backfill bio']);
        }

        $user->moreInfo()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'job' => 'مهندس',
                'education' => Education::UndergraduateDegree,
                'field_of_study' => 'کامپیوتر',
                'exercise' => Exercise::Sometimes,
                'drinking' => Drinking::Never,
                'smoking' => Smoking::Never,
            ],
        );

        foreach (TagType::collectableCases() as $type) {
            CatalogTag::attachOwn($user, $this->makeCatalogTagForType($type));
        }

        UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => "profile-photos/backfill-{$user->id}.jpg",
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);
    }

    private function makeCatalogTagForType(TagType $type): OwnTag
    {
        if ($type !== TagType::Appearance) {
            return CatalogTag::make($type->value.'-'.$type->name.'-'.uniqid(), $type);
        }

        $group = OwnTagGroup::query()->create([
            'slug' => 'backfill-appearance-'.uniqid(),
            'name' => 'Body',
            'category' => TagType::Appearance,
            'selection_mode' => OwnTagGroupSelectionMode::Multi,
            'min_selections' => 0,
            'max_selections' => 5,
            'is_required' => false,
            'sort_order' => 0,
        ]);

        return OwnTag::query()->create([
            'name' => 'ظاهر بک‌فیل '.uniqid(),
            'name_normalized' => 'ظاهر بک‌فیل '.uniqid(),
            'type' => TagType::Appearance,
            'group_id' => $group->id,
            'is_active' => true,
            'sort_order' => 0,
        ]);
    }
}
