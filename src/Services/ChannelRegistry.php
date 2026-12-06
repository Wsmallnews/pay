<?php

namespace Wsmallnews\Pay\Services;

use Closure;
use Illuminate\Support\Collection;
use Wsmallnews\Pay\Channels\AlipayChannel;
use Wsmallnews\Pay\Channels\WalletChannel;
use Wsmallnews\Pay\Channels\WechatChannel;
use Wsmallnews\Pay\Contracts\BalanceProvider;
use Wsmallnews\Pay\Contracts\Channel;
use Wsmallnews\Pay\Exceptions\PayException;

/** Finds the channel behind a code: one of the built-in ones, or one registered with Pay::extend(). */
class ChannelRegistry
{
    /** The wallet channel only exists where a package bound a balance provider. */
    public const BUILT_IN = [
        'alipay' => AlipayChannel::class,
        'wechat' => WechatChannel::class,
        'wallet' => WalletChannel::class,
    ];

    /** @var array<string, Closure|string> */
    protected array $extended = [];

    /** Teach pay a channel that yansongda does not carry; the creator is resolved on every call. */
    public function extend(string $channel, Closure | string $creator): void
    {
        $this->extended[$channel] = $creator;
    }

    public function has(string $channel): bool
    {
        return isset($this->extended[$channel]) || array_key_exists($channel, self::BUILT_IN);
    }

    /** @throws PayException when nothing provides the channel */
    public function get(string $channel): Channel
    {
        $creator = $this->extended[$channel] ?? self::BUILT_IN[$channel] ?? null;

        if ($creator === null) {
            throw new PayException("Pay channel [{$channel}] is not registered.");
        }

        return $creator instanceof Closure ? $creator($channel) : app($creator);
    }

    /** Every channel that can run right now, keyed by code. */
    public function all(): Collection
    {
        return collect([...self::BUILT_IN, ...$this->extended])
            ->keys()
            ->filter(fn (string $channel) => $channel !== 'wallet' || app()->bound(BalanceProvider::class))
            ->mapWithKeys(fn (string $channel) => [$channel => $this->get($channel)]);
    }
}
