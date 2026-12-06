<?php

namespace Wsmallnews\Pay\Filament;

use Wsmallnews\Pay\Filament\Resources\PayRecords\PayRecordResource;
use Wsmallnews\Pay\Filament\Resources\Refunds\RefundResource;
use Wsmallnews\Support\Filament\Resources\ResourceBundle;

/**
 * Panel components of the pay package, registered as one unit by the site-owning plugin.
 * The package owns no site and registers nothing by itself.
 */
final class PayBundle extends ResourceBundle
{
    public static function make(): static
    {
        return parent::make()
            ->resources([
                PayRecordResource::class,
                RefundResource::class,
            ]);
    }
}
