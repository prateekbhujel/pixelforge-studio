<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TopUpCreditsRequest extends FormRequest
{
    /**
     * @var list<int>
     */
    public const array ALLOWED_DOLLAR_AMOUNTS = [5, 25, 100];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_usd' => ['required', 'integer', Rule::in(self::ALLOWED_DOLLAR_AMOUNTS)],
        ];
    }

    public function amount(): Money
    {
        return Money::fromDollars((int) $this->validated('amount_usd'));
    }
}
