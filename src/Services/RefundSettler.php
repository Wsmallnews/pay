<?php

namespace Wsmallnews\Pay\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Money\Money;
use Wsmallnews\Pay\Data\ChannelReceipt;
use Wsmallnews\Pay\Data\RefundApplied;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\PayStatus;
use Wsmallnews\Pay\Enums\RefundStatus;
use Wsmallnews\Pay\Events\RefundFailed;
use Wsmallnews\Pay\Events\RefundSucceeded;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Pay\Services\Concerns\DispatchesAfterCommit;
use Wsmallnews\Pay\Services\Concerns\LocksPaymentRows;

/** Brings one refund to its end: succeeded with the record's totals kept, or failed with its reservation released. */
class RefundSettler
{
    use DispatchesAfterCommit;
    use LocksPaymentRows;

    public function __construct(protected Ledger $ledger) {}

    /**
     * Finalise a refund as succeeded. A receipt comes from a remote channel; a closure is run
     * inside this transaction and returns what a local channel wants kept, because its money
     * moves in that same transaction.
     *
     * @param  ChannelReceipt|Closure(Refund, PayRecord): array  $source
     *
     * @throws \Throwable
     */
    public function succeed(Refund $refund, ChannelReceipt | Closure $source): ?RefundApplied
    {
        return DB::transaction(function () use ($refund, $source): ?RefundApplied {
            $payable = $this->lockPayable($refund->refundable_type, $refund->refundable_id);

            $record = $this->lockRecord($refund->pay_record_id)
                ?? throw new PayException("Refund [{$refund->refund_sn}] has no pay record.");

            $refund = $this->lockRefund($refund->getKey());

            // A refund the channel already decided is left as it is.
            if ($refund === null || $refund->status !== RefundStatus::Processing) {
                return null;
            }

            if ($source instanceof ChannelReceipt) {
                if ($source->state !== ChannelState::Succeeded) {
                    throw new PayException("Refund [{$refund->refund_sn}] cannot succeed while the channel reports [{$source->state->value}].");
                }

                $refund->real_refund_fee = $this->refunded($refund, $source);
                $refund->transaction_id = $source->transactionId !== null
                    ? mb_substr($source->transactionId, 0, 64)
                    : null;
                $refund->channel_response = ['raw' => $source->raw];
            } else {
                $refund->channel_data = array_merge($refund->channel_data ?? [], (array) $source($refund, $record));
                $refund->real_refund_fee = $refund->refund_fee;
            }

            $record->refunded_fee = $record->refunded_fee->add($refund->real_refund_fee);

            if ($record->refunded_fee->greaterThanOrEqual($record->real_fee)) {
                $record->status = PayStatus::Refunded;
            }

            $record->save();

            $refund->status = RefundStatus::Succeeded;
            $refund->failed_reason = null;
            $refund->save();

            $stranded = $record->isStranded();

            $state = new RefundApplied(
                $refund,
                $stranded || $payable === null ? $record->real_fee : $this->ledger->received($payable),
                $stranded || $payable === null ? $record->refunded_fee : $this->ledger->refunded($payable),
                $stranded,
            );

            if ($payable !== null) {
                $payable->acceptRefund($refund, $state);
            }

            $this->afterCommit(fn () => event(new RefundSucceeded($refund, $state)));

            return $state;
        });
    }

    /** End a refund that the channel refused; what it reserved is given back to the record. */
    public function fail(Refund $refund, string $reason): void
    {
        DB::transaction(function () use ($refund, $reason): void {
            $this->lockPayable($refund->refundable_type, $refund->refundable_id);
            $this->lockRecord($refund->pay_record_id);
            $refund = $this->lockRefund($refund->getKey());

            if ($refund !== null && $refund->status === RefundStatus::Processing) {
                $this->failLocked($refund, $reason);
            }
        });
    }

    /**
     * What the channel really returned. A different amount is recorded as it arrived: the books
     * must tell what happened, so it is only reported.
     */
    protected function refunded(Refund $refund, ChannelReceipt $receipt): Money | int
    {
        if (! $receipt->amount->equals($refund->refund_fee)) {
            Log::channel(config('sn-pay.logger'))->warning(
                sprintf(
                    'pay refund amount differs: refund_sn [%s], asked [%s %s], returned [%s %s]',
                    $refund->refund_sn,
                    sn_money()->decimal($refund->refund_fee),
                    $refund->refund_fee->getCurrency()->getCode(),
                    sn_money()->decimal($receipt->amount),
                    $receipt->amount->getCurrency()->getCode(),
                ),
            );
        }

        // Another currency keeps the row's own: the raw answer holds the rest.
        return $receipt->amount->getCurrency()->equals($refund->refund_fee->getCurrency())
            ? $receipt->amount
            : (int) $receipt->amount->getAmount();
    }

    protected function failLocked(Refund $refund, string $reason): void
    {
        $refund->status = RefundStatus::Failed;
        $refund->failed_reason = mb_strimwidth($reason, 0, 250, '…');
        $refund->save();

        $this->afterCommit(fn () => event(new RefundFailed($refund, $reason)));
    }
}
