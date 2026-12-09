<?php

namespace App\Http\Requests\Api\MiniApp\Referral;

use Illuminate\Foundation\Http\FormRequest;

class ApplyReferralRequest extends FormRequest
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
            'referral_code' => ['required', 'string', 'max:16'],
        ];
    }

    public function referralCode(): string
    {
        return strtoupper(trim((string) $this->input('referral_code')));
    }
}
