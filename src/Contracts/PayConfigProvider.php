<?php

namespace Wsmallnews\Pay\Contracts;

/**
 * Where pay reads its switches and credentials. The default reads sn-pay.php; bind another
 * implementation to resolve accounts from the database (a merchant account per tenant).
 */
interface PayConfigProvider
{
    /** Whether the channel is switched on for this installation. */
    public function enabled(string $channel): bool;

    /** Payment methods the channel may offer; empty means every method the channel supports. */
    public function methods(string $channel): array;

    /** Account a payment of this payable is charged under. */
    public function accountFor(Payable $payable, string $channel): string;

    /** Parameters of one account, in the shape its channel expects. */
    public function credentials(string $channel, string $account): array;
}
