<?php

namespace Wsmallnews\Pay\Enums;

/** Why money arrived that the payable could not take. */
enum StrandReason: string
{
    /** The payable is already settled: a duplicate or excess payment. */
    case PayablePaid = 'payable_paid';

    /** The payable stopped accepting money before the payment arrived. */
    case PayableClosed = 'payable_closed';

    /** The payable row no longer exists. */
    case PayableMissing = 'payable_missing';

    /** The channel collected something other than what was asked. */
    case AmountMismatch = 'amount_mismatch';
}
