<?php

namespace Wsmallnews\Pay\Data;

use Money\Money;
use Wsmallnews\Pay\Models\PayRecord;

/** One payment applied to a document, with what the document needs to react: its total and all it collected so far. */
final class PaymentApplied
{
    /** Whether the document's total is now collected; false after a partial payment. */
    public readonly bool $fulfilled;

    public function __construct(
        public readonly PayRecord $record,
        public readonly Money $amount,
        public readonly Money $received,
    ) {
        $this->fulfilled = $this->received->greaterThanOrEqual($this->amount);
    }
}
