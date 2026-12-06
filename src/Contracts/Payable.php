<?php

namespace Wsmallnews\Pay\Contracts;

use Carbon\CarbonImmutable;
use Money\Money;
use Wsmallnews\Pay\Data\PaymentApplied;
use Wsmallnews\Pay\Data\RefundApplied;
use Wsmallnews\Pay\Enums\PayableStatus;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;

/**
 * A document that can be charged: an order, a wallet recharge, a renewal, ...
 * It is the only source of the amount and its currency; pay never converts or re-prices it.
 */
interface Payable
{
    /** Business number, kept on every record for display and reconciliation. */
    public function getPayableNo(): string;

    /** Title shown at the cashier and sent to the channel as the subject. */
    public function getPayableTitle(): string;

    /** Total to collect in its final currency, frozen when the document is created. */
    public function getPayableAmount(): Money;

    /** When the document stops taking payments; null when it does not expire. */
    public function getPayableExpiredAt(): ?CarbonImmutable;

    public function getPayableStatus(): PayableStatus;

    /** Data space of the document; pay copies it onto every record it creates. */
    public function getScopeable(): array;

    /** Tenant owning the document (null = platform), copied onto every record. */
    public function getTenantId(): int | string | null;

    /**
     * A payment was applied to this document. Runs inside the transaction that marks the
     * record paid, with this row locked: keep it idempotent and database-only.
     */
    public function acceptPayment(PayRecord $record, PaymentApplied $payment): void;

    /** A refund of an accepted payment succeeded. Same transaction and locking rules as acceptPayment(). */
    public function acceptRefund(Refund $refund, RefundApplied $refundState): void;
}
