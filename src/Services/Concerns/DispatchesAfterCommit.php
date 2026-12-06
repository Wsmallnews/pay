<?php

namespace Wsmallnews\Pay\Services\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;

/** Events about money leave after the transaction committed, so listeners never see rolled-back rows. */
trait DispatchesAfterCommit
{
    protected function afterCommit(Closure $callback): void
    {
        $connection = DB::connection();

        if ($connection->transactionLevel() === 0) {
            $callback();

            return;
        }

        $connection->afterCommit($callback);
    }
}
