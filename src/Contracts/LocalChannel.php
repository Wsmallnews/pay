<?php

namespace Wsmallnews\Pay\Contracts;

use Money\Money;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;

/**
 * Money moves inside this system (a wallet), so charging and refunding run in the
 * transaction that stores the pay record or finalises the refund.
 */
interface LocalChannel extends Channel
{
    /** Charge the payer of the record; returns the channel data kept with it. */
    public function pay(PayRecord $record): array;

    /** Units to give back for a refund amount, judged by the charge snapshot of the record. */
    public function refundUnits(PayRecord $record, Money $amount): int;

    /** Return the units planned in the refund's channel_data; the caller makes it exactly once. */
    public function refund(Refund $refund, PayRecord $record): array;
}
