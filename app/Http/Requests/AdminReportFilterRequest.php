<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class AdminReportFilterRequest extends FormRequest
{
    public const int MAX_RANGE_DAYS = 92;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reconcile' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $start = CarbonImmutable::createFromFormat('Y-m-d', $this->startDate(), 'UTC')->startOfDay();
            $end = CarbonImmutable::createFromFormat('Y-m-d', $this->endDate(), 'UTC')->startOfDay();

            if ($start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add(
                    'end_date',
                    'The report date range cannot exceed '.self::MAX_RANGE_DAYS.' days.',
                );
            }
        });
    }

    public function startDate(): string
    {
        $input = $this->validated('start_date');
        if (is_string($input) && $input !== '') {
            return $input;
        }

        return CarbonImmutable::now('UTC')->subDays(29)->toDateString();
    }

    public function endDate(): string
    {
        $input = $this->validated('end_date');
        if (is_string($input) && $input !== '') {
            return $input;
        }

        return CarbonImmutable::now('UTC')->toDateString();
    }

    public function shouldReconcile(): bool
    {
        return (bool) $this->validated('reconcile', false);
    }
}
