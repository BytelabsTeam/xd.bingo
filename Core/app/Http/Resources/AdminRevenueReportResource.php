<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminRevenueReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'from' => $this->resource['from'],
            'to' => $this->resource['to'],
            'granularity' => $this->resource['granularity'] ?? 'day',
            'timezone' => $this->resource['timezone'] ?? 'Asia/Tehran',
            'filters' => $this->resource['filters'] ?? [
                'plan_code' => null,
                'duration' => null,
            ],
            'definitions' => $this->resource['definitions'] ?? [],
            'kpis' => $this->resource['kpis'] ?? [],
            'previous_period' => $this->resource['previous_period'] ?? null,
            'series' => $this->resource['series'] ?? [
                'revenue' => [],
                'by_plan' => [],
                'by_duration' => [],
            ],
            'by_plan' => $this->resource['by_plan'] ?? [],
            'by_duration_rows' => $this->resource['by_duration_rows'] ?? [],
            'sku_matrix' => $this->resource['sku_matrix'] ?? [],
            'timing' => $this->resource['timing'] ?? [
                'by_hour' => [],
                'by_dow' => [],
                'dow_hour' => [],
            ],
            'subscription_health' => $this->resource['subscription_health'] ?? null,
            // Legacy / integration-compatible fields.
            'payments' => $this->resource['payments'],
            'by_duration' => $this->resource['by_duration'] ?? [],
        ];
    }
}
