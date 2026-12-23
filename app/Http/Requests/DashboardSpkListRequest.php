<?php

namespace App\Http\Requests;

use App\Support\SpkDashboardAnalytics;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardSpkListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', Rule::in(SpkDashboardAnalytics::DASHBOARD_LIST_KEYS)],
            'month' => ['nullable', 'date_format:Y-m'],
        ];
    }

    public function listKey(): string
    {
        return (string) $this->validated('key');
    }

    public function monthQuery(): string
    {
        $month = $this->validated('month');

        return is_string($month) ? $month : '';
    }
}
