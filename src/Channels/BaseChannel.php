<?php

namespace Wsmallnews\Pay\Channels;

use BackedEnum;
use Money\Money;
use Wsmallnews\Pay\Contracts\Channel;
use Wsmallnews\Pay\Enums\PayMethod;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;

/** What every channel shares; a channel only fills in what makes it different. */
abstract class BaseChannel implements Channel
{
    abstract protected function code(): string;

    public function getChannel(): string
    {
        return $this->code();
    }

    public function supports(Money $amount, string $method): bool
    {
        return in_array($method, $this->getMethods(), true);
    }

    public function unavailableReason(?HasSnIdentifiable $payer, Money $amount, string $method): ?string
    {
        return null;
    }

    public function refundPriority(PayRecord $record): int
    {
        return 0;
    }

    /** The name pay knows for the method; channels with a vocabulary of their own say so themselves. */
    public function getMethodLabel(string $method): ?string
    {
        return PayMethod::tryFrom($method)?->getLabel();
    }

    public function getLabel(): string
    {
        return (string) __('sn-pay::pay.channel.' . $this->code());
    }

    public function getIcon(): ?BackedEnum
    {
        return null;
    }

    public function getColor(): string
    {
        return 'primary';
    }
}
