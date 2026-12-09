<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Enums\Platform;
use App\Services\Auth\PhoneNormalizer;
use App\Enums\ReferralStatus;
use App\Enums\VerificationStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'display_name',
        'phone',
        'email',
        'password',
        'gender',
        'looking_for',
        'birth_date',
        'height',
        'province_id',
        'city_id',
        'bio',
        'self_text',
        'desired_text',
        'avatar_path',
        'has_face_in_profile',
        'verification_status',
        'active_platform',
        'active_platform_at',
        'referral_code',
        'referred_by_id',
        'referral_status',
        'referral_qualified_at',
        'referral_rewarded_at',
        'anonymous_link_slug',
        'member_preferences',
        'national_id_hash',
        'verification_birth_date',
        'verification_rejected_at',
        'profile_hidden',
        'break_enabled',
        'boost_expires_at',
        'onboarding_completed',
        'onboarding_tag_restart_used_at',
        'admin_forced_reonboarding_at',
        'admin_forced_reonboarding_reason',
        'admin_forced_reonboarding_by_id',
        'profile_completed',
        'profile_completion_version',
        'last_active_at',

        'is_admin',
        'is_beta',
        'is_support',
        'account_status',
        'deleted_at',
        'deletion_reason',
        'deleted_by_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (empty($user->referral_code)) {
                $user->referral_code = static::generateReferralCode();
            }
            if (! array_key_exists('has_face_in_profile', $user->getAttributes())) {
                $user->has_face_in_profile = false;
            }
        });
    }

    public static function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (static::query()->where('referral_code', $code)->exists());

        return $code;
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'birth_date' => 'date',
            'gender' => Gender::class,
            'looking_for' => LookingFor::class,
            'verification_status' => VerificationStatus::class,
            'active_platform' => Platform::class,
            'active_platform_at' => 'datetime',
            'onboarding_completed' => 'boolean',
            'onboarding_tag_restart_used_at' => 'datetime',
            'admin_forced_reonboarding_at' => 'datetime',
            'profile_completed' => 'boolean',
            'profile_completion_version' => 'integer',

            'referral_status' => ReferralStatus::class,
            'referral_qualified_at' => 'datetime',
            'referral_rewarded_at' => 'datetime',
            'member_preferences' => 'array',
            'verification_birth_date' => 'date',
            'verification_rejected_at' => 'datetime',
            'profile_hidden' => 'boolean',
            'break_enabled' => 'boolean',
            'has_face_in_profile' => 'boolean',
            'boost_expires_at' => 'datetime',
            'last_active_at' => 'datetime',
            'is_admin' => 'boolean',
            'is_beta' => 'boolean',
            'is_support' => 'boolean',
            'account_status' => \App\Enums\AccountStatus::class,
            'deleted_at' => 'datetime',
        ];
    }

    public function isDeleted(): bool
    {
        return $this->account_status === \App\Enums\AccountStatus::Deleted;
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_id');
    }

    public function adminForcedReonboardingBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_forced_reonboarding_by_id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_id');
    }

    public function referees(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by_id');
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function platforms(): HasMany
    {
        return $this->hasMany(UserPlatform::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(MemberSubscription::class);
    }

    public function queueEntry(): HasOne
    {
        return $this->hasOne(RandomMatchQueueEntry::class);
    }

    public function profilePhotos(): HasMany
    {
        return $this->hasMany(UserProfilePhoto::class)->orderBy('sort_order');
    }

    public function moreInfo(): HasOne
    {
        return $this->hasOne(UserMoreInfo::class);
    }

    public function geo(): HasOne
    {
        return $this->hasOne(UserGeo::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'tag_user')
            ->withPivot(['assignment_type', 'source'])
            ->withTimestamps();
    }

    /**
     * Collectable Self catalog chips for member profile surfaces (any source).
     * Excludes Behavior; Desired is not included.
     */
    public function ownTags(): BelongsToMany
    {
        $collectable = array_map(
            static fn (\App\Enums\TagType $type): string => $type->value,
            \App\Enums\TagType::collectableCases(),
        );

        return $this->belongsToMany(OwnTag::class, 'tag_user', 'user_id', 'tag_id')
            ->withPivot(['assignment_type', 'source'])
            ->wherePivot('assignment_type', \App\Enums\TagAssignmentType::Self->value)
            ->whereIn('tags.type', $collectable)
            ->withTimestamps();
    }

    /**
     * Collectable Desired (partner-preference) catalog chips (any source).
     * Excludes Behavior; Self is not included.
     */
    public function desiredTags(): BelongsToMany
    {
        $collectable = array_map(
            static fn (\App\Enums\TagType $type): string => $type->value,
            \App\Enums\TagType::collectableCases(),
        );

        return $this->belongsToMany(OwnTag::class, 'tag_user', 'user_id', 'tag_id')
            ->withPivot(['assignment_type', 'source'])
            ->wherePivot('assignment_type', \App\Enums\TagAssignmentType::Desired->value)
            ->whereIn('tags.type', $collectable)
            ->withTimestamps();
    }

    public function aiOnboardingSessions(): HasMany
    {
        return $this->hasMany(AiOnboardingSession::class);
    }

    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    public static function findByPhone(string $normalizedPhone): ?self
    {
        $normalizer = app(PhoneNormalizer::class);
        $candidates = $normalizer->matchCandidates($normalizedPhone);

        $user = static::query()->whereIn('phone', $candidates)->first();

        if ($user) {
            return $user;
        }

        return static::query()
            ->whereHas('platforms', function ($query) use ($candidates): void {
                $query->where('platform', Platform::Web)
                    ->whereIn('external_user_id', $candidates);
            })
            ->first();
    }

    public function setPhoneAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['phone'] = null;

            return;
        }

        $this->attributes['phone'] = app(PhoneNormalizer::class)->normalize($value);
    }
}
