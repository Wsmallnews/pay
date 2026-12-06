<?php

namespace Wsmallnews\Pay\Contracts;

use BackedEnum;
use Money\Money;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;

/** A way to move money: wechat, alipay, a wallet, or anything registered with Pay::extend(). */
interface Channel
{
    /** Unique code; the first half of a payment method's "channel:method" value. */
    public function getChannel(): string;

    /** Payment methods (terminals) the channel is able to run. */
    public function getMethods(): array;

    /** Whether the method can charge this amount in its currency. */
    public function supports(Money $amount, string $method): bool;

    /** Why the payer cannot use the method right now, or null when they can. */
    public function unavailableReason(?HasSnIdentifiable $payer, Money $amount, string $method): ?string;

    /** Refund order among a payable's paid records: lower first, ties go to the latest payment. */
    public function refundPriority(PayRecord $record): int;

    /** Name of a payment method as the payer should read it; null when the method needs none. */
    public function getMethodLabel(string $method): ?string;

    public function getLabel(): string;

    public function getIcon(): ?BackedEnum;

    public function getColor(): string;
}
