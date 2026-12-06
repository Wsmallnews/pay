<?php

namespace Wsmallnews\Pay\Filament\Resources\PayRecords;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;
use Wsmallnews\Pay\Filament\Resources\PayRecords\Schemas\PayRecordInfolist;
use Wsmallnews\Pay\Filament\Resources\PayRecords\Tables\PayRecordsTable;
use Wsmallnews\Pay\Support\Utils;
use Wsmallnews\Support\Filament\Resources\Concerns\ScopedQueries;

/** Read-only ledger of payment attempts; a record is written by pay alone. */
abstract class BaseResource extends Resource
{
    use ScopedQueries;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string | BackedEnum | null $activeNavigationIcon = Heroicon::CreditCard;

    protected static ?string $slug = 'pay-records';

    protected static ?string $recordTitleAttribute = 'pay_sn';

    protected static ?int $navigationSort = 2;

    public static function getModel(): string
    {
        return Utils::getPayRecordModel();
    }

    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? __('sn-pay::pay.pay_record_resource.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? __('sn-pay::pay.pay_record_resource.plural_model_label');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? __('sn-pay::pay.pay_record_resource.navigation_label');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return static::$navigationGroup ?? __('sn-pay::pay.global_default.navigation_group');
    }

    public static function table(Table $table): Table
    {
        return PayRecordsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PayRecordInfolist::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyScopeToQuery(parent::getEloquentQuery());
    }
}
