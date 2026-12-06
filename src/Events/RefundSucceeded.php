<?php

namespace Wsmallnews\Pay\Events;

use Wsmallnews\Pay\Data\RefundApplied;
use Wsmallnews\Pay\Models\Refund;

/** A refund succeeded and was applied to its payable. */
class RefundSucceeded
{
    public function __construct(
        public readonly Refund $refund,
        public readonly RefundApplied $state,
    ) {}
}
