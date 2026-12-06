<?php

namespace Wsmallnews\Pay\Services\Concerns;

use Illuminate\Database\Eloquent\Relations\Relation;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Pay\Support\Utils;

/**
 * Row locks of pay, always in the same order: the document first, then its records, then its
 * refunds. Every flow that writes one of them holds the document lock, so two payments of the
 * same document queue up instead of racing on its totals.
 */
trait LocksPaymentRows
{
    /** Lock the document row for the rest of the transaction; null when the row is gone. */
    protected function lockPayable(string $morphType, int | string $id): ?Payable
    {
        $class = Relation::getMorphedModel($morphType) ?? $morphType;

        if (! is_subclass_of($class, Payable::class)) {
            throw new PayException("Payable [{$class}] must implement " . Payable::class . '.');
        }

        /** @var Payable|null $payable */
        return $class::query()->lockForUpdate()->find($id);
    }

    protected function lockRecord(int | string $id): ?PayRecord
    {
        return Utils::getPayRecordModel()::query()->lockForUpdate()->find($id);
    }

    protected function lockRefund(int | string $id): ?Refund
    {
        return Utils::getRefundModel()::query()->lockForUpdate()->find($id);
    }
}
