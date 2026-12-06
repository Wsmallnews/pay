<?php

namespace Wsmallnews\Pay\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;
use Wsmallnews\Pay\Contracts\LocalChannel;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Contracts\RemoteChannel;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\CloseReason;
use Wsmallnews\Pay\Enums\PayStatus;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Pay\Services\Concerns\LogsPay;
use Wsmallnews\Pay\Support\Utils;

/**
 * Asks the channels what became of the attempts and refunds still open here, for when a
 * notification never arrived. Reads rows only, so it runs from the scheduler without a context.
 */
class PaymentSync
{
    use LogsPay;

    public function __construct(
        protected ChannelRegistry $channels,
        protected PaymentSettler $payments,
        protected RefundSettler $refunds,
    ) {}

    /** Everything stale, or everything open on one document. */
    public function run(?Payable $payable = null): void
    {
        $before = now()->subMinutes((int) config('sn-pay.sync.delay', 5));

        $records = Utils::getPayRecordModel()::query()->pending();
        $refunds = Utils::getRefundModel()::query()->processing();

        if ($payable !== null) {
            /** @var Payable&Model $payable */
            $records->forPayable($payable->getMorphClass(), $payable->getKey());
            $refunds->forPayable($payable->getMorphClass(), $payable->getKey());
        } else {
            // Young attempts are left to their notifications: asking at once only adds traffic.
            $records->where(fn ($query) => $query->where('expired_at', '<', now())->orWhere('created_at', '<', $before));
            $refunds->where('created_at', '<', $before);
        }

        foreach ($records->orderBy('id')->get() as $record) {
            try {
                $this->pull($record);
            } catch (Throwable $e) {
                $this->logPay('error', "pay sync failed: pay_sn [{$record->pay_sn}].", $e);
            }
        }

        foreach ($refunds->orderBy('id')->get() as $refund) {
            try {
                $this->drive($refund);
            } catch (Throwable $e) {
                $this->logPay('error', "refund sync failed: refund_sn [{$refund->refund_sn}].", $e);
            }
        }
    }

    /**
     * Make an attempt match what its channel knows: a decided one is settled, an undecided one
     * past its time is closed. $closeAfter is off when this runs from a refused close.
     */
    public function pull(PayRecord $record, bool $closeAfter = true): void
    {
        $channel = $this->channels->get($record->channel);

        if (! $channel instanceof RemoteChannel) {
            return;
        }

        $receipt = $channel->query($record);

        if ($receipt->isTerminal()) {
            $this->payments->settle($record, $receipt);

            return;
        }

        // Still payable at the channel after its time: it must stop being payable there too.
        if ($closeAfter && $record->status === PayStatus::Pending && $record->expired_at?->isPast()) {
            $this->payments->close($record, CloseReason::Expired);
            $this->closeAtChannel($record);
        }
    }

    /**
     * Ask the channel to drop the order of an attempt that ended without money. The usual refusal
     * is "already paid": the channel is then asked what really happened, and that answer settles it.
     */
    public function closeAtChannel(PayRecord $record): void
    {
        $channel = $this->channels->get($record->channel);

        if (! $channel instanceof RemoteChannel || ! ($record->channel_data['prepaid'] ?? false)) {
            return;
        }

        try {
            $channel->close($record);
        } catch (Throwable $e) {
            $this->logPay('warning', "pay close refused: pay_sn [{$record->pay_sn}].", $e);

            try {
                $this->pull($record, closeAfter: false);
            } catch (Throwable $inner) {
                $this->logPay('error', "pay reconcile failed: pay_sn [{$record->pay_sn}].", $inner);
            }
        }
    }

    /** Bring an open refund to the state its channel reports. */
    public function drive(Refund $refund): void
    {
        $channel = $this->channels->get($refund->channel);

        if ($channel instanceof LocalChannel) {
            try {
                // Its money moves in the transaction that ends it, so asking again is safe.
                DB::transaction(fn () => $this->refunds->succeed($refund, fn ($refund, $record) => $channel->refund($refund, $record)));
            } catch (Throwable $e) {
                // Money that cannot come back ends the refund instead of being retried on every run.
                $this->refunds->fail($refund, $e->getMessage());
            }

            return;
        }

        if (! $channel instanceof RemoteChannel) {
            return;
        }

        $receipt = $channel->queryRefund($refund);

        match ($receipt->state) {
            ChannelState::Succeeded => $this->refunds->succeed($refund, $receipt),
            ChannelState::Pending => null,
            default => $this->refunds->fail($refund, "Channel reported [{$receipt->state->value}]."),
        };
    }
}
