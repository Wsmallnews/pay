<?php

namespace Wsmallnews\Pay\Enums;

/** Whether a payable document still takes money, as its own model reports it. */
enum PayableStatus: string
{
    /** The document waits for money; payments are applied to it. */
    case Pending = 'pending';

    /** The document is settled; any further payment is stranded. */
    case Paid = 'paid';

    /** The document no longer accepts money; late payments are stranded. */
    case Closed = 'closed';
}
