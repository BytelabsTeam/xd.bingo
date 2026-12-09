<?php

namespace App\Exceptions;

use App\Enums\PlanFeatureKey;
use App\Support\ApiErrorCode;

class PlanAccessDeniedException extends BusinessRuleException
{
    public function __construct(PlanFeatureKey $feature)
    {
        parent::__construct(
            'Your current plan does not include this feature.',
            ApiErrorCode::PlanAccessDenied,
            ['feature' => $feature->value],
        );
    }
}
