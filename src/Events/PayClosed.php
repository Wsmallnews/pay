<?php

namespace Wsmallnews\Pay\Events;

use Wsmallnews\Pay\Enums\CloseReason;
use Wsmallnews\Pay\Models\PayRecord;

/** A payment attempt ended without money. */
class PayClosed
{
    public function __construct(
        public readonly PayRecord $record,
        public readonly CloseReason $reason,
    ) {}
}
