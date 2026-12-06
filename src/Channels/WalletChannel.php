<?php

namespace Wsmallnews\Pay\Channels;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Money\Money;
use Wsmallnews\Pay\Contracts\BalanceProvider;
use Wsmallnews\Pay\Contracts\LocalChannel;
use Wsmallnews\Pay\Contracts\PayConfigProvider;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;

/**
 * A balance inside this system. Everything about the money, conversions included, is the balance
 * provider's: the channel only carries the payer's Money to it and keeps the snapshot it returns.
 */
class WalletChannel extends BaseChannel implements LocalChannel
{
    protected function code(): string
    {
        return 'wallet';
    }

    public function getMethods(): array
    {
        $allowed = app(PayConfigProvider::class)->methods($this->code());

        return $allowed === []
            ? $this->provider()->methods()
            : array_values(array_intersect($this->provider()->methods(), $allowed));
    }

    public function supports(Money $amount, string $method): bool
    {
        return $this->provider()->supports($method);
    }

    public function unavailableReason(?HasSnIdentifiable $payer, Money $amount, string $method): ?string
    {
        return match (true) {
            $payer === null => (string) __('sn-pay::pay.errors.wallet_needs_payer'),
            ! $this->provider()->sufficient($payer, $method, $amount) => (string) __('sn-pay::pay.errors.wallet_insufficient'),
            default => null,
        };
    }

    public function refundPriority(PayRecord $record): int
    {
        return $this->provider()->refundPriority($record->pay_method);
    }

    public function getMethodLabel(string $method): ?string
    {
        return $this->provider()->methodLabel($method);
    }

    public function getIcon(): ?BackedEnum
    {
        return Heroicon::OutlinedBanknotes;
    }

    public function getColor(): string
    {
        return 'warning';
    }

    public function pay(PayRecord $record): array
    {
        return ['wallet' => $this->provider()->charge(
            $this->payer($record),
            $record->pay_method,
            $record->pay_fee,
            ['record' => $record],
        )];
    }

    public function refundUnits(PayRecord $record, Money $amount): int
    {
        return $this->provider()->refundUnits((array) ($record->channel_data['wallet'] ?? []), $amount);
    }

    public function refund(Refund $refund, PayRecord $record): array
    {
        return ['wallet' => $this->provider()->credit(
            $this->payer($record),
            $record->pay_method,
            (int) ($refund->channel_data['units'] ?? 0),
            ['refund' => $refund, 'record' => $record],
        )];
    }

    protected function provider(): BalanceProvider
    {
        return app(BalanceProvider::class);
    }

    /** The account that pays, read from the row: a refund settles without a request context. */
    protected function payer(PayRecord $record): HasSnIdentifiable
    {
        $payer = $record->payer()->first();

        if (! $payer instanceof HasSnIdentifiable) {
            throw new PayException("Pay record [{$record->pay_sn}] has no payer that can pay with a wallet.");
        }

        return $payer;
    }
}
