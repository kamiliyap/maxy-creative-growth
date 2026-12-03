<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnalyticsFilterRequest extends FormRequest
{
    public function rules(): array
    {
        $route = $this->route()->getName();
        $rules = [
            'account_id' => ['integer', 'min:1'],
            'platform' => ['string', 'max:50'],
            'username' => ['string', 'max:100'],
            'source' => ['string', 'max:100'],
            'start_date' => ['date_format:Y-m-d', 'before_or_equal:9999-12-31', 'after_or_equal:1000-01-01'],
            'end_date' => ['date_format:Y-m-d', 'before_or_equal:9999-12-31', 'after_or_equal:1000-01-01'],
            'period_type' => [Rule::in(match ($route) {
                'analytics.daily' => ['daily'],
                'analytics.monthly' => ['monthly'],
                default => ['daily', 'monthly'],
            })],
            'is_anomaly' => [Rule::in($route === 'analytics.anomalies' ? ['1', 'true'] : ['0', '1', 'true', 'false'])],
            'page' => ['integer', 'min:1'],
            'per_page' => ['integer', 'min:1', 'max:100'],
        ];
        if ($this->filled('start_date')) {
            $rules['end_date'][] = 'after_or_equal:start_date';
        }

        if ($route === 'analytics.comparison') {
            foreach (['first', 'second'] as $period) {
                $rules[$period.'_start_date'] = ['required', ...$rules['start_date']];
                $rules[$period.'_end_date'] = [
                    'required', ...$rules['start_date'], 'after_or_equal:'.$period.'_start_date',
                ];
            }
            unset($rules['start_date'], $rules['end_date']);
        }

        $allowed = match ($route) {
            'analytics.accounts' => ['account_id', 'platform', 'username', 'page', 'per_page'],
            'analytics.logs' => ['source', 'start_date', 'end_date', 'page', 'per_page'],
            'analytics.summary', 'analytics.growth', 'analytics.comparison' => array_diff(array_keys($rules), ['page', 'per_page']),
            default => array_keys($rules),
        };

        return array_intersect_key($rules, array_flip($allowed));
    }
}
