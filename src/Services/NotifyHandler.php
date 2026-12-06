<?php

namespace Wsmallnews\Pay\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Wsmallnews\Pay\Contracts\RemoteChannel;
use Wsmallnews\Pay\Data\ChannelReceipt;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\ReceiptKind;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Pay\Services\Concerns\LogsPay;
use Wsmallnews\Pay\Support\Utils;

/**
 * Where channel notifications arrive. They come on a global route, without site or tenant: the
 * rows carry everything, so a notification is matched by its number and settled from the row.
 */
class NotifyHandler
{
    use LogsPay;

    public function __construct(
        protected ChannelRegistry $channels,
        protected PaymentSettler $payments,
        protected RefundSettler $refunds,
    ) {}

    /** Answer the channel: success only when its notification was verified and taken into account. */
    public function handle(Request $request, string $channel, string $account): Response
    {
        $handler = $this->channels->get($channel);

        if (! $handler instanceof RemoteChannel) {
            throw new PayException("Pay channel [{$channel}] has no notifications.");
        }

        try {
            $receipt = $handler->verifyNotify($request, $account);
        } catch (Throwable $e) {
            $this->logPay('warning', "pay notification rejected: channel [{$channel}], account [{$account}].", $e);

            return $handler->notifyResponse(false);
        }

        if (! $this->accept($receipt, $handler, $account)) {
            return $handler->notifyResponse(false);
        }

        return $handler->notifyResponse(true);
    }

    /** Match the notification to the row this installation issued, then let it settle. */
    protected function accept(ChannelReceipt $receipt, RemoteChannel $channel, string $account): bool
    {
        $payment = $receipt->kind === ReceiptKind::Payment;

        $row = $payment
            ? Utils::getPayRecordModel()::query()->where('pay_sn', $receipt->reference)->first()
            : Utils::getRefundModel()::query()->where('refund_sn', $receipt->reference)->first();

        // A number this installation did not issue, or one issued under another account, is not ours.
        if ($row === null || $row->channel !== $channel->getChannel() || $row->account !== $account) {
            $this->logPay('warning', "pay notification matches no row: reference [{$receipt->reference}], channel [{$channel->getChannel()}], account [{$account}].");

            return false;
        }

        /** @var PayRecord|Refund $row */
        if ($payment) {
            /** @var PayRecord $row */
            $this->payments->settle($row, $receipt);

            return true;
        }

        /** @var Refund $row */
        match ($receipt->state) {
            ChannelState::Succeeded => $this->refunds->succeed($row, $receipt),
            ChannelState::Pending => null,
            default => $this->refunds->fail($row, "Channel reported [{$receipt->state->value}]."),
        };

        return true;
    }
}
