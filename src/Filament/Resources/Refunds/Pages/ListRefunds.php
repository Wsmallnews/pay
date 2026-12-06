<?php

namespace Wsmallnews\Pay\Filament\Resources\Refunds\Pages;

use Filament\Resources\Pages\ListRecords;
use Wsmallnews\Pay\Filament\Resources\Refunds\RefundResource;

class ListRefunds extends ListRecords
{
    protected static string $resource = RefundResource::class;
}
