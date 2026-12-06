<?php

namespace Wsmallnews\Pay\Data;

use Illuminate\Support\Collection;
use Money\Money;
use Wsmallnews\Pay\Enums\RefundStatus;
use Wsmallnews\Pay\Models\Refund;

/** Refunds one request created, with their state after the channels answered. */
final class RefundResult
{
    /** @param  Collection<int, Refund>  $refunds */
    public function __construct(
        public readonly Collection $refunds,
        public readonly Money $amount,
    ) {}

    /** Every refund is final and succeeded. */
    public function isCompleted(): bool
    {
        return $this->refunds->isNotEmpty()
            && $this->refunds->every(fn (Refund $refund) => $refund->status === RefundStatus::Succeeded);
    }

    public function isPending(): bool
    {
        return $this->refunds->contains(fn (Refund $refund) => $refund->status === RefundStatus::Processing);
    }

    public function failed(): Collection
    {
        return $this->refunds->filter(fn (Refund $refund) => $refund->status === RefundStatus::Failed)->values();
    }
}
