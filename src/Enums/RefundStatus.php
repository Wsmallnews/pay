<?php

namespace Wsmallnews\Pay\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Wsmallnews\Support\Enums\Traits\EnumHelper;

/** Lifecycle of one refund. */
enum RefundStatus: string implements HasColor, HasIcon, HasLabel
{
    use EnumHelper;

    case Processing = 'processing';

    case Succeeded = 'succeeded';

    case Failed = 'failed';

    public function getLabel(): ?string
    {
        return __('sn-pay::pay.refund_status.' . $this->value);
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::Processing => 'warning',
            self::Succeeded => 'success',
            self::Failed => 'danger',
        };
    }

    public function getIcon(): string | BackedEnum | null
    {
        return match ($this) {
            self::Processing => Heroicon::OutlinedClock,
            self::Succeeded => Heroicon::OutlinedCheckCircle,
            self::Failed => Heroicon::OutlinedXCircle,
        };
    }
}
