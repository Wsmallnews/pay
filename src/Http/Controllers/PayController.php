<?php

namespace Wsmallnews\Pay\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Wsmallnews\Pay\Services\NotifyHandler;

/** The one URL channels report to; verifying, matching and settling all live in NotifyHandler. */
class PayController
{
    public function __construct(protected NotifyHandler $notifications) {}

    public function notify(Request $request, string $channel, string $account): Response
    {
        return $this->notifications->handle($request, $channel, $account);
    }
}
