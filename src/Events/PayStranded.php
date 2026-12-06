<?php

namespace Wsmallnews\Pay\Events;

use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Enums\StrandReason;
use Wsmallnews\Pay\Models\PayRecord;

/** Money arrived for a payable that could not take it: a late or excess payment. */
class PayStranded
{
    public function __construct(
        public readonly PayRecord $record,
        public readonly ?Payable $payable,
        public readonly StrandReason $reason,
    ) {}
}
