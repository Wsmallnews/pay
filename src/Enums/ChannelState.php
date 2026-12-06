<?php

namespace Wsmallnews\Pay\Enums;

/** State of a payment or refund as the channel reports it. */
enum ChannelState: string
{
    /** The money moved. */
    case Succeeded = 'succeeded';

    /** The channel has not decided yet. */
    case Pending = 'pending';

    /** The channel gave up. */
    case Failed = 'failed';

    /** The channel order was closed before any money moved, or was undone after it did. */
    case Closed = 'closed';

    /** Whether the state ends the wait: nothing else will arrive for this request. */
    public function isTerminal(): bool
    {
        return $this !== self::Pending;
    }
}
