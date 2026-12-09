<?php

namespace App\Http\Resources;

use App\Services\Referral\ReferralShareUrlBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class ReferralCodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var ReferralShareUrlBuilder $builder */
        $builder = app(ReferralShareUrlBuilder::class);
        $shareUrls = $builder->buildAllForUser($this->resource);
        $shareUrl = $builder->buildForPlatform($this->resource, $this->active_platform);

        return [
            'referral_code' => $this->referral_code,
            'share_urls' => $shareUrls,
            'share_url' => $shareUrl,
            'referral_status' => $this->referral_status?->value,
        ];
    }
}
