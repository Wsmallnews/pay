<?php

namespace Wsmallnews\Pay\Services\Concerns;

use Illuminate\Support\Facades\Log;
use Throwable;

/** Payment traffic goes to the channel sn-pay.php names, apart from the application log. */
trait LogsPay
{
    protected function logPay(string $level, string $message, ?Throwable $exception = null): void
    {
        Log::channel(config('sn-pay.logger'))->{$level}(
            $message,
            $exception === null ? [] : ['exception' => $exception],
        );
    }
}
