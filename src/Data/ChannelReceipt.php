<?php

namespace Wsmallnews\Pay\Data;

use Carbon\CarbonImmutable;
use Money\Money;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\ReceiptKind;
use Wsmallnews\Pay\Exceptions\PayException;

/** What a channel reported about one payment or refund, already verified and normalised. */
final class ChannelReceipt
{
    public function __construct(
        public readonly ReceiptKind $kind,
        public readonly ChannelState $state,
        public readonly string $reference,
        public readonly Money $amount,
        public readonly ?string $transactionId = null,
        public readonly ?CarbonImmutable $occurredAt = null,
        public readonly mixed $buyer = null,
        public readonly mixed $raw = null,
    ) {
        if ($amount->isNegative()) {
            throw new PayException('A channel receipt amount cannot be negative.');
        }
    }

    public function isTerminal(): bool
    {
        return $this->state->isTerminal();
    }
}
