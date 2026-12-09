<?php

namespace App\Exceptions;

use RuntimeException;

class FeatureDisabledException extends RuntimeException
{
    public function __construct(
        public readonly string $feature,
        string $message = 'این قابلیت فعلاً غیرفعال است و تا دقایقی یا چند ساعت دیگر دوباره فعال می‌شود.',
    ) {
        parent::__construct($message);
    }
}
