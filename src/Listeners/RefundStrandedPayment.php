<?php

namespace Wsmallnews\Pay\Listeners;

use Throwable;
use Wsmallnews\Pay\Enums\StrandReason;
use Wsmallnews\Pay\Events\PayStranded;
use Wsmallnews\Pay\PayManager;
use Wsmallnews\Pay\Services\Concerns\LogsPay;

/**
 * Returns money that arrived on a document which could not take it. An attempt that collected
 * something other than what was asked is left alone: what to send back is then judged by hand.
 */
class RefundStrandedPayment
{
    use LogsPay;

    public function __construct(protected PayManager $pay) {}

    public function handle(PayStranded $event): void
    {
        if (! config('sn-pay.stranded.auto_refund', true) || $event->reason === StrandReason::AmountMismatch) {
            return;
        }

        $paySn = $event->record->pay_sn;

        try {
            if (! $this->pay->refund($event->record)->reason($event->reason->value)->submit()->isCompleted()) {
                $this->logPay('warning', "stranded payment is not returned yet: pay_sn [{$paySn}].");
            }
        } catch (Throwable $e) {
            $this->logPay('error', "stranded payment could not be returned: pay_sn [{$paySn}].", $e);
        }
    }
}
