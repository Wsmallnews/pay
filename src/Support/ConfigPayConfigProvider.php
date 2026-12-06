<?php

namespace Wsmallnews\Pay\Support;

use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Contracts\PayConfigProvider;
use Wsmallnews\Pay\Exceptions\PayException;

/** Switches and credentials as sn-pay.php declares them: one installation, one set of accounts. */
class ConfigPayConfigProvider implements PayConfigProvider
{
    public function enabled(string $channel): bool
    {
        return (bool) config("sn-pay.channels.{$channel}.enabled", false);
    }

    public function methods(string $channel): array
    {
        return (array) config("sn-pay.channels.{$channel}.methods", []);
    }

    public function accountFor(Payable $payable, string $channel): string
    {
        return (string) config('sn-pay.default_account', 'default');
    }

    public function credentials(string $channel, string $account): array
    {
        $credentials = config("sn-pay.channels.{$channel}.accounts.{$account}");

        if (! is_array($credentials)) {
            throw new PayException("Pay channel [{$channel}] has no account [{$account}] in sn-pay.channels.");
        }

        return $credentials;
    }
}
