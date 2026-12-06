<?php

namespace Wsmallnews\Pay\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Wsmallnews\Support\Enums\Traits\EnumHelper;

/** Lifecycle of one payment attempt. */
enum PayStatus: string implements HasColor, HasIcon, HasLabel
{
    use EnumHelper;

    case Pending = 'pending';

    case Paid = 'paid';

    case Closed = 'closed';

    case Refunded = 'refunded';

    public function getLabel(): ?string
    {
        return __('sn-pay::pay.pay_status.' . $this->value);
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Paid => 'success',
            self::Closed => 'gray',
            self::Refunded => 'danger',
        };
    }

    public function getIcon(): string | BackedEnum | null
    {
        return match ($this) {
            self::Pending => Heroicon::OutlinedClock,
            self::Paid => Heroicon::OutlinedCheckCircle,
            self::Closed => Heroicon::OutlinedNoSymbol,
            self::Refunded => Heroicon::OutlinedArrowUturnLeft,
        };
    }
}
