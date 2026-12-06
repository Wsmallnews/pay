<?php

namespace Wsmallnews\Pay\Filament\Resources\Refunds;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use Wsmallnews\Pay\Filament\Resources\Refunds\Schemas\RefundInfolist;
use Wsmallnews\Pay\Filament\Resources\Refunds\Tables\RefundsTable;
use Wsmallnews\Pay\Support\Utils;
use Wsmallnews\Support\Filament\Resources\Concerns\ScopedQueries;

/** Read-only ledger of refunds; a refund is written by pay alone. */
abstract class BaseResource extends Resource
{
    use ScopedQueries;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string | BackedEnum | null $activeNavigationIcon = Heroicon::ArrowUturnLeft;

    protected static ?string $slug = 'pay-refunds';

    protected static ?string $recordTitleAttribute = 'refund_sn';

    protected static ?int $navigationSort = 3;

    public static function getModel(): string
    {
        return Utils::getRefundModel();
    }

    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? __('sn-pay::pay.refund_resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? __('sn-pay::pay.refund_resource.plural_model_label');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? __('sn-pay::pay.refund_resource.navigation_label');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return static::$navigationGroup ?? __('sn-pay::pay.global_default.navigation_group');
    }

    public static function table(Table $table): Table
    {
        return RefundsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return RefundInfolist::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyScopeToQuery(parent::getEloquentQuery());
    }
}
