<?php

namespace Wsmallnews\Pay\Filament\Resources\Refunds\Tables;

use Filament\Actions\ViewAction;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Wsmallnews\Pay\Contracts\Channel;
use Wsmallnews\Pay\Enums\RefundStatus;
use Wsmallnews\Pay\Filament\Support\ChannelLabels;
use Wsmallnews\Pay\Services\ChannelRegistry;
use Wsmallnews\Support\Filament\Actions\ActionComponents;
use Wsmallnews\Support\Filament\Filters\FilterComponents;
use Wsmallnews\Support\Filament\Tables\ColumnComponents;

class RefundsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                static::idColumn(),
                static::refundSnColumn(),
                static::paySnColumn(),
                static::refundableColumn(),
                static::channelColumn(),
                static::refundFeeColumn(),
                static::realRefundFeeColumn(),
                static::statusColumn(),
                static::failedReasonColumn(),
                static::createdAtColumn(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with(['payRecord', 'refundable']))
            ->defaultSort('id', 'desc')
            ->searchPlaceholder(__('sn-pay::pay.refund_table.search_placeholder'))
            ->filtersFormWidth(Width::Medium)
            ->filters([
                FilterComponents::statusFilter(RefundStatus::class),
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

    protected static function refundSnColumn(): TextColumn
    {
        return TextColumn::make('refund_sn')
            ->label(__('sn-pay::pay.column.refund_sn'))
            ->searchable()
            ->copyable()
            ->toggleable();
    }

    protected static function paySnColumn(): TextColumn
    {
        return TextColumn::make('payRecord.pay_sn')
            ->label(__('sn-pay::pay.column.pay_sn'))
            ->searchable()
            ->copyable()
            ->toggleable();
    }

    protected static function refundableColumn(): TextColumn
    {
        return ColumnComponents::morphColumn(
            'refundable_type',
            __('sn-pay::pay.column.refundable'),
            fn ($record) => $record->refundable,
            fn ($record) => $record->refundable_type,
            fn ($record) => $record->refundable_id,
        );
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

    protected static function refundFeeColumn(): TextColumn
    {
        return ColumnComponents::moneyColumn('refund_fee', currency: fn ($record) => $record->currency, label: __('sn-pay::pay.column.refund_fee'));
    }

    protected static function realRefundFeeColumn(): TextColumn
    {
        return ColumnComponents::moneyColumn('real_refund_fee', currency: fn ($record) => $record->currency, label: __('sn-pay::pay.column.real_refund_fee'));
    }

    protected static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label(__('sn-pay::pay.column.status'))
            ->badge();
    }

    protected static function failedReasonColumn(): TextColumn
    {
        return TextColumn::make('failed_reason')
            ->label(__('sn-pay::pay.column.failed_reason'))
            ->wrap()
            ->placeholder('—')
            ->toggleable(isToggledHiddenByDefault: true);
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
