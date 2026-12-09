<?php

namespace App\Exceptions;

use App\Enums\PlanFeatureKey;
use App\Support\ApiErrorCode;

class PlanQuotaExceededException extends BusinessRuleException
{
    public function __construct(PlanFeatureKey $feature, int $limit, int $used)
    {
        parent::__construct(
            'You have used all of this feature on your current plan.',
            ApiErrorCode::PlanQuotaExceeded,
            [
                'feature' => $feature->value,
                'limit' => $limit,
                'used' => $used,
                'remaining' => max(0, $limit - $used),
            ],
        );
    }
}
