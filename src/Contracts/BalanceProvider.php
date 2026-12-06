<?php

namespace Wsmallnews\Pay\Contracts;

use Money\Money;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;

/**
 * The balances behind the wallet channel. pay only knows this contract; the wallet package
 * implements and binds it. Conversions are the provider's own business: pay hands over the
 * payable's Money and stores whatever snapshot comes back, to be replayed on refund.
 */
interface BalanceProvider
{
    /** Wallet methods (type references such as "sn-shop.balance") that can pay. */
    public function methods(): array;

    /** Name of a wallet method as the payer reads it. */
    public function methodLabel(string $method): ?string;

    public function supports(string $method): bool;

    /** Whether the payer's balance covers the amount; nothing is debited. */
    public function sufficient(HasSnIdentifiable $payer, string $method, Money $amount): bool;

    /**
     * Debit inside the caller's transaction; returns the snapshot to keep with the pay record.
     * Throws a user-visible exception when the balance is short or the method is unusable.
     *
     * @param  array{record: PayRecord}  $context
     */
    public function charge(HasSnIdentifiable $payer, string $method, Money $amount, array $context): array;

    /** Refund order among paid records: lower first, so currency balances go before points. */
    public function refundPriority(string $method): int;

    /** Units an amount of the charged currency is worth by a charge snapshot, rounded proportionally. */
    public function refundUnits(array $snapshot, Money $amount): int;

    /**
     * Credit units back. Settles the original charge, so it must not read the request context.
     *
     * @param  array{refund: Refund, record: PayRecord}  $context
     */
    public function credit(HasSnIdentifiable $payer, string $method, int $units, array $context): array;
}
