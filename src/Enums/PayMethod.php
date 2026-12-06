<?php

namespace Wsmallnews\Pay\Enums;

use Filament\Support\Contracts\HasLabel;
use Wsmallnews\Support\Enums\Traits\EnumHelper;

/** Payment terminals of the built-in remote channels; a wallet method is its wallet type reference instead. */
enum PayMethod: string implements HasLabel
{
    use EnumHelper;

    case Mp = 'mp';

    case Mini = 'mini';

    case App = 'app';

    case H5 = 'h5';

    case Scan = 'scan';

    case Web = 'web';

    case Wap = 'wap';

    public function getLabel(): ?string
    {
        return __('sn-pay::pay.method.' . $this->value);
    }
}
