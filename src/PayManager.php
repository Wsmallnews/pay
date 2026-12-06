<?php

namespace Wsmallnews\Pay;

use BackedEnum;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Collection;
use Money\Money;
use Wsmallnews\Pay\Contracts\Channel;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Contracts\PayConfigProvider;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Services\ChannelRegistry;
use Wsmallnews\Pay\Services\CheckoutRequest;
use Wsmallnews\Pay\Services\Ledger;
use Wsmallnews\Pay\Services\PaymentSync;
use Wsmallnews\Pay\Services\RefundRequest;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;

/**
 * The entry point of pay, behind the Pay facade. It keeps nothing of a call: the checkout and
 * refund objects are made for one call each, so the manager itself can be a singleton.
 */
class PayManager
{
    public function __construct(
        protected Application $app,
        protected ChannelRegistry $channels,
    ) {}

    /** Teach pay a channel that yansongda does not carry; a built-in code can be replaced this way. */
    public function extend(string $channel, Closure | string $creator): void
    {
        $this->channels->extend($channel, $creator);
    }

    public function channel(string $channel): Channel
    {
        return $this->channels->get($channel);
    }

    /** Channels switched on and runnable right now, keyed by code. */
    public function channels(): Collection
    {
        return $this->channels->all()
            ->filter(fn (Channel $channel) => $this->config()->enabled($channel->getChannel()));
    }

    /**
     * Payment methods the payer may choose for the document. A method the channel cannot run is
     * left out; one the payer cannot use right now stays in, with the reason.
     *
     * @return array<int, array{value: string, channel: string, method: string, label: string, method_label: string|null, icon: BackedEnum|null, color: string, unavailable: string|null}>
     */
    public function options(Payable $payable, ?HasSnIdentifiable $payer = null): array
    {
        $amount = $this->app->make(Ledger::class)->remaining($payable);

        return $this->channels()->flatMap(function (Channel $channel) use ($payer, $amount): array {
            $allowed = $this->config()->methods($channel->getChannel());

            $methods = $allowed === []
                ? $channel->getMethods()
                : array_values(array_intersect($channel->getMethods(), $allowed));

            $methods = array_filter($methods, fn (string $method) => $channel->supports($amount, $method));

            return array_map(fn (string $method) => [
                'value' => $channel->getChannel() . ':' . $method,
                'channel' => $channel->getChannel(),
                'method' => $method,
                'label' => $channel->getLabel(),
                'method_label' => $channel->getMethodLabel($method),
                'icon' => $channel->getIcon(),
                'color' => $channel->getColor(),
                'unavailable' => $channel->unavailableReason($payer, $amount, $method),
            ], $methods);
        })->values()->all();
    }

    /** Start a payment attempt; the rest of the call is chosen on the returned object. */
    public function checkout(Payable $payable, ?HasSnIdentifiable $payer = null): CheckoutRequest
    {
        return $this->app->make(CheckoutRequest::class, ['payable' => $payable, 'payer' => $payer]);
    }

    /** Give money back on a document, or on one of its records; the rest is chosen on the returned object. */
    public function refund(Payable | PayRecord $document): RefundRequest
    {
        return $this->app->make(RefundRequest::class, ['document' => $document]);
    }

    /** Collected by the payments applied to the document. */
    public function received(Payable $payable): Money
    {
        return $this->app->make(Ledger::class)->received($payable);
    }

    /** What can still be returned on the document. */
    public function refundable(Payable $payable): Money
    {
        return $this->app->make(Ledger::class)->refundable($payable);
    }

    /** What the document still waits for. */
    public function remaining(Payable $payable): Money
    {
        return $this->app->make(Ledger::class)->remaining($payable);
    }

    /** Ask the channels about what is still open: everything stale, or one document's. */
    public function sync(?Payable $payable = null): void
    {
        $this->app->make(PaymentSync::class)->run($payable);
    }

    /** Switches and credentials; resolved on every call, never kept. */
    public function config(): PayConfigProvider
    {
        return $this->app->make(PayConfigProvider::class);
    }
}
