<?php

namespace Wsmallnews\Pay\Filament\Resources\Refunds;

use Closure;
use Filament\Tables\Table;
use Wsmallnews\Pay\Filament\Resources\Refunds\Pages\ListRefunds;
use Wsmallnews\Pay\Filament\Resources\Refunds\Pages\ViewRefund;
use Wsmallnews\Support\Filament\Concerns\CanBeConfigured;
use Wsmallnews\Support\Filament\Resources\ResourceConfiguration;

final class RefundResource extends BaseResource
{
    use CanBeConfigured;

    protected static ?string $configurationClass = ResourceConfiguration::class;

    public static function getPages(): array
    {
        return [
            'index' => ListRefunds::route('/'),
            'view' => ViewRefund::route('/{record}'),
        ];
    }

    public static function table(Table $table): Table
    {
        $resolveTable = self::resolveCustomProperty('table');

        return $resolveTable instanceof Closure ? $resolveTable($table, self::class) : parent::table($table);
    }
}
