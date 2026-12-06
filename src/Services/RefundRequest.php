<?php

namespace Wsmallnews\Pay\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Money\Money;
use Throwable;
use Wsmallnews\Pay\Contracts\LocalChannel;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Contracts\RemoteChannel;
use Wsmallnews\Pay\Data\RefundResult;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\RefundStatus;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Pay\Services\Concerns\LocksPaymentRows;
use Wsmallnews\Pay\Support\Utils;

/**
 * Gives money back on a document, or on one of its records, started with Pay::refund(). A new
 * one is made for every call. The plan is stored in a transaction that reserves its amounts;
 * the channels are asked after it, so an unreachable gateway never leaves a reservation behind.
 */
class RefundRequest
{
    use LocksPaymentRows;

    protected ?Money $amount = null;

    protected string $reason = '';

    /**
     * @param  Payable|PayRecord  $document  The document to refund, or one record of it (a stranded payment)
     */
    public function __construct(
        protected Payable | PayRecord $document,
        protected Ledger $ledger,
        protected RefundSettler $settler,
        protected ChannelRegistry $channels,
    ) {}

    /** Part of what can be returned; without it everything is. */
    public function amount(Money $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function reason(string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    /**
     * @throws PayException when more is asked than the channels can return
     * @throws Throwable
     */
    public function submit(): RefundResult
    {
        [$refunds, $amount] = DB::transaction(fn (): array => $this->plan());

        $refunds->each(fn (Refund $refund) => $this->execute($refund));

        return new RefundResult($refunds->map(fn (Refund $refund) => $refund->fresh()), $amount);
    }

    /**
     * Spread the amount over the records that can return it, and reserve it with one refund per record.
     *
     * @return array{Collection<int, Refund>, Money}
     */
    protected function plan(): array
    {
        $target = $this->document;

        // Lock order: the document, then its records.
        if ($target instanceof PayRecord) {
            $this->lockPayable($target->payable_type, $target->payable_id);

            $records = collect([$this->lockRecord($target->getKey())])->filter();
            $everything = $target->refundable();
        } else {
            /** @var Payable&Model $target */
            $payable = $this->lockPayable($target->getMorphClass(), $target->getKey())
                ?? throw new PayException(__('sn-pay::pay.errors.payable_missing'));

            $records = $this->ledger->accepted($payable, true);
            $everything = $this->ledger->refundable($payable);
        }

        // Currency balances go before points; within one channel, the latest payment is returned first.
        $records = $records
            ->sortBy([
                fn (PayRecord $record) => $this->channels->get($record->channel)->refundPriority($record),
                fn (PayRecord $record) => -($record->paid_at?->getTimestamp() ?? 0),
                fn (PayRecord $record) => -$record->id,
            ])
            ->values();

        $left = $this->amount ?? $everything;
        $refunds = collect();
        $planned = [];

        if ($this->amount !== null && ! $this->amount->isPositive()) {
            throw new PayException(__('sn-pay::pay.errors.invalid_amount'));
        }

        if (! $left->isPositive()) {
            throw new PayException(__('sn-pay::pay.errors.not_refundable'));
        }

        foreach ($records as $record) {
            if ($left->isZero()) {
                break;
            }

            $available = $this->ledger->recordRefundable($record, true);

            if ($available->isZero()) {
                continue;
            }

            $part = $available->lessThan($left) ? $available : $left;

            $refunds->push($refund = $this->createRefund($record, $part, $planned[$record->id] ?? null));

            $planned[$record->id] = [
                'amount' => ($planned[$record->id]['amount'] ?? $this->zero($part))->add($part),
                'units' => ($planned[$record->id]['units'] ?? 0) + (int) ($refund->channel_data['units'] ?? 0),
            ];

            $left = $left->subtract($part);
        }

        if ($left->isPositive()) {
            throw new PayException(__('sn-pay::pay.errors.not_refundable'));
        }

        return [$refunds, $this->amount ?? $everything];
    }

    protected function createRefund(PayRecord $record, Money $part, ?array $earlier): Refund
    {
        $channel = $this->channels->get($record->channel);

        /** @var Refund $refund */
        $refund = Utils::getRefundModel()::query()->create([
            'team_id' => $record->team_id,
            'scope_type' => $record->scope_type,
            'scope_id' => $record->scope_id,
            'pay_record_id' => $record->getKey(),
            'refund_sn' => get_sn($record->payer_id ?: 0, 'R'),
            'refundable_type' => $record->payable_type,
            'refundable_id' => $record->payable_id,
            'channel' => $record->channel,
            'pay_method' => $record->pay_method,
            'account' => $record->account,
            'currency' => $record->currency,
            'refund_fee' => $part,
            'real_refund_fee' => 0,
            'status' => RefundStatus::Processing,
            'remark' => $this->reason !== '' ? $this->reason : null,
            'channel_data' => $channel instanceof LocalChannel
                ? ['units' => $this->units($record, $channel, $part, $earlier)]
                : null,
        ]);

        return $refund;
    }

    /**
     * Units a local channel gives back for this part. They are judged by the running total of the
     * record, so rounding never loses the last unit of one.
     *
     * @param  array{amount: Money, units: int}|null  $earlier  What this request already planned on the record
     */
    protected function units(PayRecord $record, LocalChannel $channel, Money $part, ?array $earlier): int
    {
        $history = $record->refunds()->getQuery()->whereIn('status', [RefundStatus::Processing, RefundStatus::Succeeded])->get();

        $usedAmount = $history
            ->filter(fn (Refund $refund) => $refund->status === RefundStatus::Processing)
            ->reduce(fn (Money $carry, Refund $refund) => $carry->add($refund->refund_fee), $record->refunded_fee);

        $usedUnits = $history->sum(fn (Refund $refund) => (int) ($refund->channel_data['units'] ?? 0));

        return $channel->refundUnits(
            $record,
            $usedAmount->add($earlier['amount'] ?? $this->zero($part))->add($part),
        ) - $usedUnits - ($earlier['units'] ?? 0);
    }

    /** Ask the channel for one planned refund; a refusal ends it and releases its reservation. */
    protected function execute(Refund $refund): void
    {
        $channel = $this->channels->get($refund->channel);

        try {
            if ($channel instanceof LocalChannel) {
                // The money comes back in the transaction that marks the refund succeeded.
                DB::transaction(fn () => $this->settler->succeed($refund, fn ($refund, $record) => $channel->refund($refund, $record)));

                return;
            }

            if (! $channel instanceof RemoteChannel) {
                throw new PayException("Pay channel [{$refund->channel}] moves money neither locally nor remotely.");
            }

            $receipt = $channel->refund($refund);

            match ($receipt->state) {
                ChannelState::Succeeded => $this->settler->succeed($refund, $receipt),
                ChannelState::Pending => null,
                default => $this->settler->fail($refund, "Channel reported [{$receipt->state->value}]."),
            };
        } catch (Throwable $e) {
            $this->settler->fail($refund, $e->getMessage());
        }
    }

    protected function zero(Money $money): Money
    {
        return sn_money()->fromMinor(0, $money->getCurrency()->getCode());
    }
}
