<?php

namespace App\Http\Requests\Api;

use App\DTO\Integration\IntegrationMemberSyncData;
use Illuminate\Foundation\Http\FormRequest;

class IntegrationPlatformSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'external_user_id' => ['required', 'string', 'max:255'],
            'member_sync' => ['nullable', 'array'],
            'member_sync.profile_snapshot' => ['nullable', 'array'],
            'member_sync.profile_snapshot.display_name' => ['nullable', 'string', 'max:255'],
            'member_sync.profile_snapshot.gender' => ['nullable', 'string', 'max:16'],
            'member_sync.profile_snapshot.birth_date' => ['nullable', 'date', 'before:today'],
            'member_sync.profile_snapshot.bio' => ['nullable', 'string', 'max:2000'],
            'member_sync.profile_snapshot.avatar_ref' => ['nullable', 'string', 'max:512'],
            'member_sync.metadata' => ['nullable', 'array'],
            'member_sync.referral_code' => ['nullable', 'string', 'max:16'],
        ];
    }

    public function externalUserId(): string
    {
        return $this->validated('external_user_id');
    }

    public function syncData(): ?IntegrationMemberSyncData
    {
        return IntegrationMemberSyncData::fromArray($this->validated('member_sync'));
    }
}
