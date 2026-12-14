<?php

declare(strict_types=1);

namespace App\Enums;

enum LedgerEntryType: string
{
    case CreditTopUp = 'credit_top_up';
    case GenerationHold = 'generation_hold';
    case GenerationSettlementRefund = 'generation_settlement_refund';
    case GenerationSettlementCharge = 'generation_settlement_charge';
    case GenerationRefund = 'generation_refund';

    public function label(): string
    {
        return match ($this) {
            self::CreditTopUp => 'Credit top-up',
            self::GenerationHold => 'Generation hold',
            self::GenerationSettlementRefund => 'Settlement release',
            self::GenerationSettlementCharge => 'Settlement adjustment',
            self::GenerationRefund => 'Failed generation refund',
        };
    }
}
