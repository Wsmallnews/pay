<?php

namespace Wsmallnews\Pay\Filament\Resources\PayRecords;

use Closure;
use Filament\Tables\Table;
use Wsmallnews\Pay\Filament\Resources\PayRecords\Pages\ListPayRecords;
use Wsmallnews\Pay\Filament\Resources\PayRecords\Pages\ViewPayRecord;
use Wsmallnews\Support\Filament\Concerns\CanBeConfigured;
use Wsmallnews\Support\Filament\Resources\ResourceConfiguration;

final class PayRecordResource extends BaseResource
{
    use CanBeConfigured;

    protected static ?string $configurationClass = ResourceConfiguration::class;

    public static function getPages(): array
    {
        return [
            'index' => ListPayRecords::route('/'),
            'view' => ViewPayRecord::route('/{record}'),
        ];
    }

    public static function table(Table $table): Table
    {
        $resolveTable = self::resolveCustomProperty('table');

        return $resolveTable instanceof Closure ? $resolveTable($table, self::class) : parent::table($table);
    }
}
