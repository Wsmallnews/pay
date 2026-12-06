<?php

namespace Wsmallnews\Pay\Enums;

/** Why a pending payment attempt ended without money. */
enum CloseReason: string
{
    /** A newer attempt for the same payable replaced it. */
    case Superseded = 'superseded';

    /** Its expiry passed. */
    case Expired = 'expired';

    /** The channel order could not be created. */
    case PrepayFailed = 'prepay_failed';

    /** The channel reported it closed or failed. */
    case ChannelClosed = 'channel_closed';
}
