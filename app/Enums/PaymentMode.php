<?php

namespace App\Enums;

/** or_headers.trans_type. One place for the label and badge tone, as pm_modes() was. */
enum PaymentMode: int
{
    case Cash = 1;
    case Check = 2;
    case MoneyOrder = 3;
    case Lddap = 4;
    case Eft = 5;

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Check => 'Check',
            self::MoneyOrder => 'Money Order',
            self::Lddap => 'LDDAP',
            self::Eft => 'Electronic Fund Transfer (EFT)',
        };
    }

    /** The compact form for narrow columns. */
    public function shortLabel(): string
    {
        return $this === self::Eft ? 'EFT' : $this->label();
    }

    /** A Badge tone from the kit. */
    public function tone(): string
    {
        return match ($this) {
            self::Cash => 'neutral',
            self::Check => 'info',
            self::MoneyOrder => 'warning',
            self::Lddap => 'success',
            self::Eft => 'info',
        };
    }
}
