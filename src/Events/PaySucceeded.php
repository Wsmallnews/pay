<?php

namespace Wsmallnews\Pay\Events;

use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Models\PayRecord;

/**
 * One payment record was marked paid and applied to its payable.
 * Several records may pay one payable, so this is not "the order is paid": the payable announces that itself.
 */
class PaySucceeded
{
    public function __construct(
        public readonly PayRecord $record,
        public readonly Payable $payable,
    ) {}
}
