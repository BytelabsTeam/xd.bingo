<?php

namespace App\Http\Requests\Api;

use App\DTO\Discovery\ReportUserData;
use Illuminate\Foundation\Http\FormRequest;

class DiscoveryReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reported_user_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toDto(): ReportUserData
    {
        return new ReportUserData(
            reportedUserId: (int) $this->validated('reported_user_id'),
            reason: $this->validated('reason'),
        );
    }
}
