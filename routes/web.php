<?php

use Illuminate\Support\Facades\Route;
use Wsmallnews\Pay\Http\Controllers\PayController;

/*
|--------------------------------------------------------------------------
| Where channels report back
|--------------------------------------------------------------------------
|
| POST {route_prefix}/notify/{channel}/{account}
|
| One URL for every remote channel and merchant account. A notification arrives without
| site or tenant context: it is matched by the number it carries and settled from that row.
| Channels call servers, not browsers, so the route carries no session or CSRF middleware.
|
*/

Route::post(config('sn-pay.route_prefix', 'pay') . '/notify/{channel}/{account}', [PayController::class, 'notify'])
    ->name('sn-pay.notify');
