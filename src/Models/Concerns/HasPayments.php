<?php

namespace Wsmallnews\Pay\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Money\Money;
use Wsmallnews\Pay\Services\Ledger;
use Wsmallnews\Pay\Support\Utils;

/**
 * Payments of a model that implements Payable: the ownership getter and the relations.
 * Pair it with `implements Payable`; the document itself supplies amounts, status and the two hooks.
 */
trait HasPayments
{
    /** Tenant read from the row, so it is the same with or without a request context. */
    public function getTenantId(): int | string | null
    {
        return $this->getAttribute('team_id');
    }

    public function payRecords(): MorphMany
    {
        return $this->morphMany(Utils::getPayRecordModel(), 'payable');
    }

    public function payRefunds(): MorphMany
    {
        return $this->morphMany(Utils::getRefundModel(), 'refundable');
    }

    /** Collected by the payments that were applied to this document. */
    public function received(): Money
    {
        return app(Ledger::class)->received($this);
    }

    public function refundable(): Money
    {
        return app(Ledger::class)->refundable($this);
    }
}
