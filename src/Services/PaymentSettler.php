<?php

namespace Wsmallnews\Pay\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Money\Money;
use Wsmallnews\Pay\Contracts\LocalChannel;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Data\ChannelReceipt;
use Wsmallnews\Pay\Data\PaymentApplied;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\CloseReason;
use Wsmallnews\Pay\Enums\PayableStatus;
use Wsmallnews\Pay\Enums\PayStatus;
use Wsmallnews\Pay\Enums\StrandReason;
use Wsmallnews\Pay\Events\PayClosed;
use Wsmallnews\Pay\Events\PayStranded;
use Wsmallnews\Pay\Events\PaySucceeded;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Services\Concerns\DispatchesAfterCommit;
use Wsmallnews\Pay\Services\Concerns\LocksPaymentRows;
use Wsmallnews\Pay\Support\Utils;

/**
 * Moves one payment attempt to its end: paid and applied to the document, closed without money,
 * or stranded when money arrived that the document could not take.
 */
class PaymentSettler
{
    use DispatchesAfterCommit;
    use LocksPaymentRows;

    public function __construct(protected Ledger $ledger) {}

    /**
     * Apply what the channel reported about an attempt. An attempt closed here that the channel
     * later reports paid is reopened first: local bookkeeping must never lose money that moved.
     *
     * @throws \Throwable
     */
    public function settle(PayRecord $record, ChannelReceipt $receipt): ?PaymentApplied
    {
        return DB::transaction(function () use ($record, $receipt): ?PaymentApplied {
            // The attempt's document cannot change, so its lock is taken before the row is reloaded.
            $payable = $this->lockPayable($record->payable_type, $record->payable_id);
            $record = $this->lockRecord($record->getKey());

            if ($record === null || ! $receipt->isTerminal()) {
                return null;
            }

            $reopen = $record->status === PayStatus::Closed && $receipt->state === ChannelState::Succeeded;

            if ($record->status !== PayStatus::Pending && ! $reopen) {
                return null;
            }

            // Evidence first, whatever the outcome: the channel's answer travels with the attempt.
            $record->transaction_id = $receipt->transactionId !== null
                ? mb_substr($receipt->transactionId, 0, 64)
                : $record->transaction_id;
            $record->channel_response = ['raw' => $receipt->raw];

            if ($receipt->state !== ChannelState::Succeeded) {
                $this->closeLocked($record, CloseReason::ChannelClosed);

                return null;
            }

            $record->status = PayStatus::Paid;
            $record->closed_at = null;
            $record->closed_reason = null;
            $record->real_fee = $this->collected($record, $receipt);
            $record->paid_at = $receipt->occurredAt ?? now();
            $record->save();

            return $this->apply($record, $payable, $receipt);
        });
    }

    /**
     * A local channel charges inside the checkout transaction: the attempt is paid the moment that
     * transaction commits, so nothing arrives late and nothing strands. The caller holds the
     * document lock and created the record in the same transaction.
     *
     * @throws \Throwable
     */
    public function capture(PayRecord $record, Payable $payable, LocalChannel $channel): PaymentApplied
    {
        $record->channel_data = $channel->pay($record);
        $record->status = PayStatus::Paid;
        $record->real_fee = $record->pay_fee;
        $record->paid_at = now();
        $record->save();

        $payment = new PaymentApplied($record, $payable->getPayableAmount(), $this->ledger->received($payable));

        $payable->acceptPayment($record, $payment);

        $this->afterCommit(fn () => event(new PaySucceeded($record, $payable)));

        return $payment;
    }

    /** Close a pending attempt without money; an attempt that already ended is left alone. */
    public function close(PayRecord $record, CloseReason $reason): void
    {
        DB::transaction(function () use ($record, $reason): void {
            $this->lockPayable($record->payable_type, $record->payable_id);
            $record = $this->lockRecord($record->getKey());

            if ($record !== null) {
                $this->closeLocked($record, $reason);
            }
        });
    }

    /**
     * Close the document's attempts still waiting for the channel; their channel orders are
     * dropped once the surrounding transaction has committed.
     * The caller holds the document lock.
     *
     * @return Collection<int, PayRecord>
     */
    public function supersede(Payable $payable, ?PayRecord $keep = null): Collection
    {
        /** @var Payable&Model $payable */
        $query = Utils::getPayRecordModel()::query()
            ->pending()
            ->forPayable($payable->getMorphClass(), $payable->getKey())
            ->when($keep !== null, fn ($query) => $query->whereKeyNot($keep->getKey()))
            ->orderBy('id');

        $others = $query->lockForUpdate()->get();

        $others->each(fn (PayRecord $other) => $this->closeLocked($other, CloseReason::Superseded));

        $this->afterCommit(
            fn () => $others->each(
                fn (PayRecord $other) => app(PaymentSync::class)->closeAtChannel($other),
            ),
        );

        return $others;
    }

    /** Give the money to the document, or strand it when the document cannot take it. */
    protected function apply(PayRecord $record, ?Payable $payable, ChannelReceipt $receipt): ?PaymentApplied
    {
        if (! $receipt->amount->equals($record->pay_fee)) {
            $this->strand($record, $payable, StrandReason::AmountMismatch);

            return null;
        }

        $received = $payable?->getPayableStatus() === PayableStatus::Pending
            ? $this->ledger->received($payable, true)
            : null;

        if ($received?->greaterThan($payable->getPayableAmount())) {
            $this->strand($record, $payable, StrandReason::PayablePaid);

            return null;
        }

        if ($payable === null || $received === null) {
            $this->strand($record, $payable, match (true) {
                $payable === null => StrandReason::PayableMissing,
                $payable->getPayableStatus() === PayableStatus::Closed => StrandReason::PayableClosed,
                default => StrandReason::PayablePaid,
            });

            return null;
        }

        $payment = new PaymentApplied($record, $payable->getPayableAmount(), $received);

        $payable->acceptPayment($record, $payment);

        $this->afterCommit(fn () => event(new PaySucceeded($record, $payable)));

        // Nothing is left to collect: the other attempts must stop being payable.
        if ($payment->fulfilled) {
            $this->supersede($payable, $record);
        }

        return $payment;
    }

    /** What the channel collected. A receipt in another currency keeps the row's own: the raw answer holds the rest. */
    protected function collected(PayRecord $record, ChannelReceipt $receipt): Money | int
    {
        $expected = $record->pay_fee->getCurrency();

        return $receipt->amount->getCurrency()->equals($expected)
            ? $receipt->amount
            : (int) $receipt->amount->getAmount();
    }

    protected function strand(PayRecord $record, ?Payable $payable, StrandReason $reason): void
    {
        $record->stranded_at = now();
        $record->stranded_reason = $reason->value;
        $record->save();

        $this->afterCommit(fn () => event(new PayStranded($record, $payable, $reason)));
    }

    protected function closeLocked(PayRecord $record, CloseReason $reason): void
    {
        if ($record->status !== PayStatus::Pending) {
            return;
        }

        $record->status = PayStatus::Closed;
        $record->closed_at = now();
        $record->closed_reason = $reason->value;
        $record->save();

        $this->afterCommit(fn () => event(new PayClosed($record, $reason)));
    }
}
