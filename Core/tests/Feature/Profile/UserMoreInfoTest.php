<?php

namespace Tests\Feature\Profile;

use App\Enums\AccountStatus;
use App\Enums\Drinking;
use App\Enums\Education;
use App\Enums\Exercise;
use App\Enums\Smoking;
use App\Models\User;
use App\Models\UserMoreInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Admin\AdminTestCase;

class UserMoreInfoTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_more_info_options_catalog_returns_enum_groups_and_text_fields(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Outside member.http.retired — SPA uses authenticated HTTP (like location catalogs).
        $response = $this->getJson('/api/profile/more-info/options')->assertOk();

        $response->assertJsonPath('education.selection_mode', 'single')
            ->assertJsonPath('education.nullable', true)
            ->assertJsonPath('exercise.selection_mode', 'single')
            ->assertJsonPath('drinking.selection_mode', 'single')
            ->assertJsonPath('smoking.selection_mode', 'single')
            ->assertJsonPath('text_fields.job.max_length', 20)
            ->assertJsonPath('text_fields.job.nullable', true)
            ->assertJsonPath('text_fields.field_of_study.max_length', 20)
            ->assertJsonPath('text_fields.field_of_study.nullable', true);

        $educationIds = collect($response->json('education.options'))->pluck('id')->all();
        $this->assertSame(Education::values(), $educationIds);

        $exerciseIds = collect($response->json('exercise.options'))->pluck('id')->all();
        $this->assertSame(Exercise::values(), $exerciseIds);

        $drinkingIds = collect($response->json('drinking.options'))->pluck('id')->all();
        $this->assertSame(Drinking::values(), $drinkingIds);

        $smokingIds = collect($response->json('smoking.options'))->pluck('id')->all();
        $this->assertSame(Smoking::values(), $smokingIds);

        $firstEducation = $response->json('education.options.0');
        $this->assertSame('HighSchool', $firstEducation['id']);
        $this->assertSame(Education::HighSchool->label(), $firstEducation['label']);
        $this->assertNotSame('', $firstEducation['label']);
    }

    public function test_more_info_options_remain_invokable_over_member_rpc(): void
    {
        $this->assertTrue(
            \App\Support\MemberRpcPathPolicy::isInvokable('profile/more-info/options', 'GET'),
        );
    }

    public function test_put_profile_accepts_nested_more_info_object(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'more_info' => [
                'job' => 'پزشک',
                'education' => Education::GraduateDegree->value,
                'smoking' => Smoking::Never->value,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('more_info.job', 'پزشک')
            ->assertJsonPath('more_info.education', Education::GraduateDegree->value)
            ->assertJsonPath('more_info.smoking', Smoking::Never->value);

        $this->assertDatabaseHas('user_more_infos', [
            'user_id' => $user->id,
            'job' => 'پزشک',
            'education' => Education::GraduateDegree->value,
            'smoking' => Smoking::Never->value,
        ]);
    }

    public function test_put_profile_top_level_more_info_fields_win_over_nested(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'job' => 'مهندس',
            'more_info' => [
                'job' => 'پزشک',
                'exercise' => Exercise::EveryDay->value,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('more_info.job', 'مهندس')
            ->assertJsonPath('more_info.exercise', Exercise::EveryDay->value);
    }

    public function test_guest_cannot_fetch_more_info_options(): void
    {
        $this->getJson('/api/profile/more-info/options')->assertUnauthorized();
    }

    public function test_own_profile_returns_null_more_info_when_no_row(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('more_info.job', null)
            ->assertJsonPath('more_info.education', null)
            ->assertJsonPath('more_info.field_of_study', null)
            ->assertJsonPath('more_info.exercise', null)
            ->assertJsonPath('more_info.drinking', null)
            ->assertJsonPath('more_info.smoking', null);
    }

    public function test_put_profile_can_update_job_alone(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['job' => 'مهندس نرم‌افز'])
            ->assertOk()
            ->assertJsonPath('more_info.job', 'مهندس نرم‌افز')
            ->assertJsonPath('more_info.education', null);

        $this->assertDatabaseHas('user_more_infos', [
            'user_id' => $user->id,
            'job' => 'مهندس نرم‌افز',
            'education' => null,
        ]);
    }

    public function test_put_profile_can_update_each_enum_field_alone(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['education' => Education::UndergraduateDegree->value])
            ->assertOk()
            ->assertJsonPath('more_info.education', Education::UndergraduateDegree->value);

        $this->putJson('/api/profile', ['exercise' => Exercise::Frequently->value])
            ->assertOk()
            ->assertJsonPath('more_info.exercise', Exercise::Frequently->value);

        $this->putJson('/api/profile', ['drinking' => Drinking::Socially->value])
            ->assertOk()
            ->assertJsonPath('more_info.drinking', Drinking::Socially->value);

        $this->putJson('/api/profile', ['smoking' => Smoking::Never->value])
            ->assertOk()
            ->assertJsonPath('more_info.smoking', Smoking::Never->value);

        $this->putJson('/api/profile', ['field_of_study' => 'کامپیوتر'])
            ->assertOk()
            ->assertJsonPath('more_info.field_of_study', 'کامپیوتر');

        $row = UserMoreInfo::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($row);
        $this->assertSame(Education::UndergraduateDegree, $row->education);
        $this->assertSame(Exercise::Frequently, $row->exercise);
        $this->assertSame(Drinking::Socially, $row->drinking);
        $this->assertSame(Smoking::Never, $row->smoking);
        $this->assertSame('کامپیوتر', $row->field_of_study);
    }

    public function test_put_profile_can_update_multiple_more_info_fields_together(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'job' => 'طراح',
            'education' => Education::InCollege->value,
            'field_of_study' => 'هنر',
            'exercise' => Exercise::EveryDay->value,
            'drinking' => Drinking::Rarely->value,
            'smoking' => Smoking::Socially->value,
        ])
            ->assertOk()
            ->assertJsonPath('more_info.job', 'طراح')
            ->assertJsonPath('more_info.education', Education::InCollege->value)
            ->assertJsonPath('more_info.field_of_study', 'هنر')
            ->assertJsonPath('more_info.exercise', Exercise::EveryDay->value)
            ->assertJsonPath('more_info.drinking', Drinking::Rarely->value)
            ->assertJsonPath('more_info.smoking', Smoking::Socially->value);
    }

    public function test_put_profile_can_clear_more_info_fields_with_null(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        UserMoreInfo::query()->create([
            'user_id' => $user->id,
            'job' => 'مهندس',
            'education' => Education::HighSchool,
            'field_of_study' => 'ریاضی',
            'exercise' => Exercise::Sometimes,
            'drinking' => Drinking::Never,
            'smoking' => Smoking::Regularly,
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'job' => null,
            'education' => null,
            'field_of_study' => null,
            'exercise' => null,
            'drinking' => null,
            'smoking' => null,
        ])
            ->assertOk()
            ->assertJsonPath('more_info.job', null)
            ->assertJsonPath('more_info.education', null)
            ->assertJsonPath('more_info.field_of_study', null)
            ->assertJsonPath('more_info.exercise', null)
            ->assertJsonPath('more_info.drinking', null)
            ->assertJsonPath('more_info.smoking', null);

        $row = UserMoreInfo::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->job);
        $this->assertNull($row->education);
        $this->assertNull($row->field_of_study);
        $this->assertNull($row->exercise);
        $this->assertNull($row->drinking);
        $this->assertNull($row->smoking);
    }

    public function test_put_profile_rejects_invalid_enum_and_overlong_text(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['education' => 'None'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['education']);

        $this->putJson('/api/profile', ['exercise' => 'Daily'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['exercise']);

        $this->putJson('/api/profile', ['drinking' => 'Alot'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['drinking']);

        $this->putJson('/api/profile', ['smoking' => 'None'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['smoking']);

        $this->putJson('/api/profile', ['job' => str_repeat('ا', 21)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['job']);

        $this->putJson('/api/profile', ['field_of_study' => str_repeat('ب', 21)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['field_of_study']);
    }

    public function test_public_profile_includes_more_info(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $target = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        UserMoreInfo::query()->create([
            'user_id' => $target->id,
            'job' => 'پزشک',
            'education' => Education::GraduateDegree,
            'exercise' => Exercise::AlmostNever,
            'drinking' => Drinking::Sober,
            'smoking' => Smoking::Never,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson("/api/profile/{$target->id}")
            ->assertOk()
            ->assertJsonPath('more_info.job', 'پزشک')
            ->assertJsonPath('more_info.education', Education::GraduateDegree->value)
            ->assertJsonPath('more_info.field_of_study', null)
            ->assertJsonPath('more_info.exercise', Exercise::AlmostNever->value)
            ->assertJsonPath('more_info.drinking', Drinking::Sober->value)
            ->assertJsonPath('more_info.smoking', Smoking::Never->value);
    }

    public function test_admin_overview_includes_more_info_read_only(): void
    {
        $member = User::factory()->create();
        UserMoreInfo::query()->create([
            'user_id' => $member->id,
            'job' => 'معلم',
            'education' => Education::PhdOrHigher,
            'smoking' => Smoking::Socially,
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/overview")
            ->assertOk()
            ->assertJsonPath('member.more_info.job', 'معلم')
            ->assertJsonPath('member.more_info.education', Education::PhdOrHigher->value)
            ->assertJsonPath('member.more_info.smoking', Smoking::Socially->value)
            ->assertJsonPath('member.more_info.exercise', null);
    }

    public function test_own_profile_cache_reflects_more_info_after_update(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('more_info.job', null);

        $this->putJson('/api/profile', ['job' => 'نویسنده'])
            ->assertOk()
            ->assertJsonPath('more_info.job', 'نویسنده');

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('more_info.job', 'نویسنده');
    }

    public function test_partial_more_info_update_does_not_wipe_other_fields(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        UserMoreInfo::query()->create([
            'user_id' => $user->id,
            'job' => 'مهندس',
            'education' => Education::HighSchool,
            'exercise' => Exercise::Frequently,
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['smoking' => Smoking::Regularly->value])
            ->assertOk()
            ->assertJsonPath('more_info.job', 'مهندس')
            ->assertJsonPath('more_info.education', Education::HighSchool->value)
            ->assertJsonPath('more_info.exercise', Exercise::Frequently->value)
            ->assertJsonPath('more_info.smoking', Smoking::Regularly->value);
    }
}
