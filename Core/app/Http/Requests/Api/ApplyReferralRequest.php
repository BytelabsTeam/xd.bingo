<?php

namespace App\Http\Requests\Api;

use App\DTO\Referral\ApplyReferralCodeData;
use Illuminate\Foundation\Http\FormRequest;

class ApplyReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'referral_code' => ['required', 'string', 'max:16'],
        ];
    }

    public function toDto(): ApplyReferralCodeData
    {
        return new ApplyReferralCodeData(
            referralCode: $this->validated('referral_code'),
        );
    }
}
