<?php

namespace Wsmallnews\Pay\Events;

use Wsmallnews\Pay\Models\Refund;

/** A refund failed; the amount it reserved is refundable again. */
class RefundFailed
{
    public function __construct(
        public readonly Refund $refund,
        public readonly string $reason,
    ) {}
}
