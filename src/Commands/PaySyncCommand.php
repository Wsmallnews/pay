<?php

namespace Wsmallnews\Pay\Commands;

use Illuminate\Console\Command;
use Wsmallnews\Pay\Services\PaymentSync;

/** Asks the channels about what is still open; what fails is logged there, and the next run asks again. */
class PaySyncCommand extends Command
{
    protected $signature = 'sn-pay:sync';

    protected $description = '向支付渠道核对仍未结束的支付单与退款单';

    public function handle(PaymentSync $sync): int
    {
        $sync->run();

        return self::SUCCESS;
    }
}
