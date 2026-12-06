<?php

namespace Wsmallnews\Pay\Data;

use Wsmallnews\Pay\Enums\PayStatus;
use Wsmallnews\Pay\Models\PayRecord;

/** Outcome of a payment attempt. */
final class PaymentResult
{
    public function __construct(
        public readonly PayRecord $record,
        public readonly bool $pending,
        public readonly mixed $payload = null,
    ) {}

    /** False while the channel has not reported the money; payload then holds what the client needs. */
    public function isPaid(): bool
    {
        return $this->record->status === PayStatus::Paid;
    }
}
