<?php

namespace Wsmallnews\Pay\Facades;

use Illuminate\Support\Facades\Facade;
use Wsmallnews\Pay\PayManager;

/**
 * @method static void extend(string $channel, \Closure|string $creator)
 * @method static \Wsmallnews\Pay\Contracts\Channel channel(string $channel)
 * @method static \Illuminate\Support\Collection<string, \Wsmallnews\Pay\Contracts\Channel> channels()
 * @method static array<int, array{value: string, channel: string, method: string, label: string, method_label: string|null, icon: \BackedEnum|null, color: string, unavailable: string|null}> options(\Wsmallnews\Pay\Contracts\Payable $payable, ?\Wsmallnews\Support\Contracts\HasSnIdentifiable $payer = null)
 * @method static \Wsmallnews\Pay\Services\CheckoutRequest checkout(\Wsmallnews\Pay\Contracts\Payable $payable, ?\Wsmallnews\Support\Contracts\HasSnIdentifiable $payer = null)
 * @method static \Wsmallnews\Pay\Services\RefundRequest refund(\Wsmallnews\Pay\Contracts\Payable|\Wsmallnews\Pay\Models\PayRecord $document)
 * @method static \Money\Money received(\Wsmallnews\Pay\Contracts\Payable $payable)
 * @method static \Money\Money refundable(\Wsmallnews\Pay\Contracts\Payable $payable)
 * @method static \Money\Money remaining(\Wsmallnews\Pay\Contracts\Payable $payable)
 * @method static void sync(?\Wsmallnews\Pay\Contracts\Payable $payable = null)
 * @method static \Wsmallnews\Pay\Contracts\PayConfigProvider config()
 *
 * @see PayManager
 */
class Pay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PayManager::class;
    }
}
