<?php

namespace Wsmallnews\Pay\Data;

use Money\Money;
use Wsmallnews\Pay\Models\Refund;

/** One refund that reached its end, with the totals of the payable's accepted payments. */
final class RefundApplied
{
    public function __construct(
        public readonly Refund $refund,
        public readonly Money $received,
        public readonly Money $refunded,
        public readonly bool $stranded,
    ) {}

    /** Every accepted payment of the payable has been returned. */
    public function isFullyRefunded(): bool
    {
        return ! $this->stranded
            && $this->received->isPositive()
            && $this->refunded->greaterThanOrEqual($this->received);
    }

    public function remaining(): Money
    {
        return $this->received->subtract($this->refunded);
    }
}
