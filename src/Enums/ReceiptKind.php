<?php

namespace Wsmallnews\Pay\Enums;

/** What a channel message is about; the reference is then a pay_sn or a refund_sn. */
enum ReceiptKind: string
{
    case Payment = 'payment';

    case Refund = 'refund';
}
