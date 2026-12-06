<?php

namespace Wsmallnews\Pay\Filament\Resources\PayRecords\Tables;

use Filament\Actions\ViewAction;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Wsmallnews\Pay\Contracts\Channel;
use Wsmallnews\Pay\Enums\PayStatus;
use Wsmallnews\Pay\Filament\Support\ChannelLabels;
use Wsmallnews\Pay\Services\ChannelRegistry;
use Wsmallnews\Support\Filament\Actions\ActionComponents;
use Wsmallnews\Support\Filament\Filters\FilterComponents;
use Wsmallnews\Support\Filament\Tables\ColumnComponents;

class PayRecordsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                static::idColumn(),
                static::paySnColumn(),
                static::payerColumn(),
                static::payableColumn(),
                static::channelColumn(),
                static::payMethodColumn(),
                static::payFeeColumn(),
                static::realFeeColumn(),
                static::refundedFeeColumn(),
                static::statusColumn(),
                static::paidAtColumn(),
                static::createdAtColumn(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['payer', 'payable']))
            ->defaultSort('id', 'desc')
            ->searchPlaceholder(__('sn-pay::pay.pay_record_table.search_placeholder'))
            ->filtersFormWidth(Width::Medium)
            ->filters([
                FilterComponents::statusFilter(PayStatus::class),
                static::channelFilter(),
                ...FilterComponents::createUpdateRangeFilter(),
            ])
            ->recordActions([
                ...ActionComponents::recordActions([
                    ViewAction::make(),
                ]),
            ])
            ->toolbarActions([])
            ->striped();
    }

    // ========================= Columns =========================

    protected static function idColumn(): TextColumn
    {
        return TextColumn::make('id')
            ->label('ID')
            ->searchable()
            ->sortable()
            ->alignCenter()
            ->toggleable();
    }

    protected static function paySnColumn(): TextColumn
    {
        return TextColumn::make('pay_sn')
            ->label(__('sn-pay::pay.column.pay_sn'))
            ->searchable()
            ->copyable()
            ->toggleable();
    }

    protected static function payerColumn(): TextColumn
    {
        return ColumnComponents::morphColumn(
            'payer_type',
            __('sn-pay::pay.column.payer'),
            fn ($record) => $record->payer,
            fn ($record) => $record->payer_type,
            fn ($record) => $record->payer_id,
        );
    }

    protected static function payableColumn(): TextColumn
    {
        return ColumnComponents::morphColumn(
            'payable_type',
            __('sn-pay::pay.column.payable'),
            fn ($record) => $record->payable,
            fn ($record) => $record->payable_type,
            fn ($record) => $record->payable_id,
        )->description(fn ($record) => $record->payable_no);
    }

    protected static function channelColumn(): TextColumn
    {
        return TextColumn::make('channel')
            ->label(__('sn-pay::pay.column.channel'))
            ->badge()
            ->formatStateUsing(fn ($state) => ChannelLabels::channelLabel($state))
            ->color(fn ($state) => ChannelLabels::channelColor($state))
            ->toggleable();
    }

    protected static function payMethodColumn(): TextColumn
    {
        return TextColumn::make('pay_method')
            ->label(__('sn-pay::pay.column.pay_method'))
            ->formatStateUsing(fn ($state, $record) => ChannelLabels::methodLabel($record->channel, $state))
            ->toggleable();
    }

    protected static function payFeeColumn(): TextColumn
    {
        return ColumnComponents::moneyColumn('pay_fee', currency: fn ($record) => $record->currency, label: __('sn-pay::pay.column.pay_fee'));
    }

    protected static function realFeeColumn(): TextColumn
    {
        return ColumnComponents::moneyColumn('real_fee', currency: fn ($record) => $record->currency, label: __('sn-pay::pay.column.real_fee'));
    }

    protected static function refundedFeeColumn(): TextColumn
    {
        return ColumnComponents::moneyColumn('refunded_fee', currency: fn ($record) => $record->currency, label: __('sn-pay::pay.column.refunded_fee'));
    }

    /** The status badge carries why the attempt closed or stranded, when it did. */
    protected static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label(__('sn-pay::pay.column.status'))
            ->badge()
            ->description(fn ($record) => match (true) {
                $record->stranded_reason !== null => __('sn-pay::pay.strand_reason.' . $record->stranded_reason),
                $record->closed_reason !== null => __('sn-pay::pay.close_reason.' . $record->closed_reason),
                default => null,
            });
    }

    protected static function paidAtColumn(): TextColumn
    {
        return TextColumn::make('paid_at')
            ->label(__('sn-pay::pay.column.paid_at'))
            ->sortable()
            ->toggleable();
    }

    protected static function createdAtColumn(): TextColumn
    {
        return TextColumn::make('created_at')
            ->label(__('sn-pay::pay.column.created_at'))
            ->sortable()
            ->toggleable();
    }

    // ========================= Filters =========================

    protected static function channelFilter(): SelectFilter
    {
        return SelectFilter::make('channel')
            ->label(__('sn-pay::pay.column.channel'))
            ->options(fn () => collect(app(ChannelRegistry::class)->all())
                ->mapWithKeys(fn (Channel $channel) => [$channel->getChannel() => $channel->getLabel()])
                ->all());
    }
}
