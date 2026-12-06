<?php

namespace Wsmallnews\Pay\Filament\Resources\PayRecords\Pages;

use Filament\Resources\Pages\ListRecords;
use Wsmallnews\Pay\Filament\Resources\PayRecords\PayRecordResource;

class ListPayRecords extends ListRecords
{
    protected static string $resource = PayRecordResource::class;
}
