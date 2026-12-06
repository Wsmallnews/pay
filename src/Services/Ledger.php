<?php

namespace Wsmallnews\Pay\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Money\Money;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Pay\Support\Utils;

/**
 * What was collected on and returned from a document, summed from rows by explicit keys.
 * No request context is read, so a channel notification without a site settles like a cashier.
 */
class Ledger
{
    /** Collected by the payments that were applied to the document. */
    public function received(Payable $payable, bool $lock = false): Money
    {
        /** @var Payable&Model $payable */
        return $this->accepted($payable, $lock)->reduce(
            fn (Money $carry, PayRecord $record) => $carry->add($record->real_fee),
            $this->zero($payable->getPayableAmount()),
        );
    }

    /** Returned on the document's accepted payments. */
    public function refunded(Payable $payable, bool $lock = false): Money
    {
        /** @var Payable&Model $payable */
        return $this->accepted($payable, $lock)->reduce(
            fn (Money $carry, PayRecord $record) => $carry->add($record->refunded_fee),
            $this->zero($payable->getPayableAmount()),
        );
    }

    /**
     * What can still be returned on the document: collected, minus returned, minus what refunds
     * already in flight have reserved.
     */
    public function refundable(Payable $payable): Money
    {
        /** @var Payable&Model $payable */
        $records = $this->accepted($payable);

        $refunded = $records->reduce(
            fn (Money $carry, PayRecord $record) => $carry->add($record->refunded_fee),
            $this->zero($payable->getPayableAmount()),
        );

        return $this->received($payable)
            ->subtract($refunded)
            ->subtract($this->reserved($records->pluck('id')->all(), $payable->getPayableAmount()));
    }

    /** What the document still waits for; never negative. */
    public function remaining(Payable $payable): Money
    {
        $amount = $payable->getPayableAmount();
        $received = $this->received($payable);

        return $received->lessThan($amount) ? $amount->subtract($received) : $this->zero($amount);
    }

    /** Collected on the record, minus returned, minus what refunds already in flight have reserved. */
    public function recordRefundable(PayRecord $record, bool $lock = false): Money
    {
        $reserved = $this->reserved([$record->getKey()], $record->real_fee, $lock);

        return $record->real_fee->subtract($record->refunded_fee, $reserved);
    }

    /**
     * Attempts whose money was applied to the document, oldest first; stranded ones are left out.
     *
     * @return Collection<int, PayRecord>
     */
    public function accepted(Payable $payable, bool $lock = false): Collection
    {
        /** @var Payable&Model $payable */
        $query = Utils::getPayRecordModel()::query()
            ->accepted()
            ->forPayable($payable->getMorphClass(), $payable->getKey())
            ->orderBy('id');

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    /** Sums still reserved by refunds the channel has not decided, over the given records. */
    protected function reserved(array $recordIds, Money $alike, bool $lock = false): Money
    {
        if ($recordIds === []) {
            return $this->zero($alike);
        }

        $query = Utils::getRefundModel()::query()->processing()->whereIn('pay_record_id', $recordIds);

        return ($lock ? $query->lockForUpdate() : $query)->get()->reduce(
            fn (Money $carry, Refund $refund) => $carry->add($refund->refund_fee),
            $this->zero($alike),
        );
    }

    protected function zero(Money $money): Money
    {
        return sn_money()->fromMinor(0, $money->getCurrency()->getCode());
    }
}
