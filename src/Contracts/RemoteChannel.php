<?php

namespace Wsmallnews\Pay\Contracts;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Wsmallnews\Pay\Data\ChannelReceipt;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;

/**
 * Money moves outside this system: the payer finishes at the channel and the channel reports back.
 * Every call here talks to the channel, so pay keeps all of them outside database transactions.
 */
interface RemoteChannel extends Channel
{
    /** Create the channel order; the return value is whatever the client needs to finish the payment. */
    public function prepay(PayRecord $record, array $extra): mixed;

    /** Current state of the payment, as the channel reports it. */
    public function query(PayRecord $record): ChannelReceipt;

    /** Make the channel order unpayable. */
    public function close(PayRecord $record): void;

    /** Verify a notification and translate it into a payment or refund receipt. */
    public function verifyNotify(Request $request, string $account): ChannelReceipt;

    /** The answer that tells the channel whether its notification was handled. */
    public function notifyResponse(bool $success): Response;

    /** Ask the channel to refund; it answers right away, the money may follow later. */
    public function refund(Refund $refund): ChannelReceipt;

    /** Current state of the refund, as the channel reports it. */
    public function queryRefund(Refund $refund): ChannelReceipt;
}
