<?php

namespace App\Http\Requests\Api\MiniApp\Referral;

use Illuminate\Foundation\Http\FormRequest;

class PrepareReferralShareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'share_url' => ['required', 'string', 'max:500'],
            'referral_code' => ['nullable', 'string', 'max:16'],
        ];
    }

    public function shareUrl(): string
    {
        return trim((string) $this->input('share_url'));
    }

    public function referralCode(): string
    {
        return strtoupper(trim((string) $this->input('referral_code', '')));
    }
}
