<?php

namespace Wsmallnews\Pay\Filament\Support;

use Wsmallnews\Pay\Contracts\Channel;
use Wsmallnews\Pay\Services\ChannelRegistry;

/** How channels and their methods read in the panel; a channel that is gone keeps its stored code. */
class ChannelLabels
{
    public static function channel(?string $code): ?Channel
    {
        return $code === null ? null : app(ChannelRegistry::class)->all()->get($code);
    }

    public static function channelLabel(?string $code): ?string
    {
        return static::channel($code)?->getLabel() ?? $code;
    }

    public static function channelColor(?string $code): string
    {
        return static::channel($code)?->getColor() ?? 'gray';
    }

    public static function methodLabel(?string $channel, ?string $method): ?string
    {
        return static::channel($channel)?->getMethodLabel((string) $method) ?? $method;
    }
}
