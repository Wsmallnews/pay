<?php

namespace Wsmallnews\Pay\Filament\Resources\PayRecords\Schemas;

use Filament\Infolists;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Phiki\Grammar\Grammar;
use Wsmallnews\Pay\Filament\Support\ChannelLabels;
use Wsmallnews\Support\Helpers\FilamentModelHelper;

class PayRecordInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make(__('sn-pay::pay.infolist.attempt'))->columns(3)->schema([
                Infolists\Components\TextEntry::make('pay_sn')
                    ->label(__('sn-pay::pay.column.pay_sn'))
                    ->copyable(),
                Infolists\Components\TextEntry::make('status')
                    ->label(__('sn-pay::pay.column.status'))
                    ->badge(),
                Infolists\Components\TextEntry::make('pay_method')
                    ->label(__('sn-pay::pay.column.pay_method'))
                    ->formatStateUsing(fn ($state, $record) => ChannelLabels::methodLabel($record->channel, $state)),

                Infolists\Components\TextEntry::make('channel')
                    ->label(__('sn-pay::pay.column.channel'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => ChannelLabels::channelLabel($state))
                    ->color(fn ($state) => ChannelLabels::channelColor($state)),
                Infolists\Components\TextEntry::make('account')
                    ->label(__('sn-pay::pay.column.account')),
                Infolists\Components\TextEntry::make('currency')
                    ->label(__('sn-pay::pay.column.currency')),

                static::money('pay_fee'),
                static::money('real_fee'),
                static::money('refunded_fee'),

                Infolists\Components\TextEntry::make('payer')
                    ->label(__('sn-pay::pay.column.payer'))
                    ->state(fn ($record) => $record->payer ? FilamentModelHelper::getTitle($record->payer) : "{$record->payer_type}#{$record->payer_id}"),
                Infolists\Components\TextEntry::make('payable_no')
                    ->label(__('sn-pay::pay.column.payable'))
                    ->state(fn ($record) => $record->payable_no ?? "{$record->payable_type}#{$record->payable_id}"),
                Infolists\Components\TextEntry::make('title')
                    ->label(__('sn-pay::pay.column.title')),

                Infolists\Components\TextEntry::make('transaction_id')
                    ->label(__('sn-pay::pay.column.transaction_id'))
                    ->copyable()
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('paid_at')
                    ->label(__('sn-pay::pay.column.paid_at'))
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('expired_at')
                    ->label(__('sn-pay::pay.column.expired_at'))
                    ->placeholder('—'),

                Infolists\Components\TextEntry::make('closed_reason')
                    ->label(__('sn-pay::pay.infolist.closed'))
                    ->formatStateUsing(fn ($state, $record) => __('sn-pay::pay.close_reason.' . $state) . " · {$record->closed_at}")
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('stranded_reason')
                    ->label(__('sn-pay::pay.infolist.stranded'))
                    ->formatStateUsing(fn ($state, $record) => __('sn-pay::pay.strand_reason.' . $state) . " · {$record->stranded_at}")
                    ->color('danger')
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('created_at')
                    ->label(__('sn-pay::pay.column.created_at')),
            ]),

            Schemas\Components\Section::make(__('sn-pay::pay.infolist.channel_data'))->columnSpanFull()->schema([
                Infolists\Components\CodeEntry::make('channel_data')
                    ->label(__('sn-pay::pay.column.channel_data'))
                    ->jsonFlags(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                    ->copyable()
                    ->grammar(Grammar::Json)
                    ->columnSpanFull(),
                Infolists\Components\CodeEntry::make('channel_response')
                    ->label(__('sn-pay::pay.column.channel_response'))
                    ->jsonFlags(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                    ->copyable()
                    ->grammar(Grammar::Json)
                    ->columnSpanFull(),
            ]),

            Schemas\Components\Section::make(__('sn-pay::pay.infolist.refunds'))->columnSpanFull()->schema([
                Infolists\Components\RepeatableEntry::make('refunds')
                    ->hiddenLabel()
                    ->state(fn ($record) => $record->refunds()->get())
                    ->schema([
                        Infolists\Components\TextEntry::make('refund_sn')
                            ->label(__('sn-pay::pay.column.refund_sn'))
                            ->copyable(),
                        Infolists\Components\TextEntry::make('refund_fee')
                            ->label(__('sn-pay::pay.column.refund_fee'))
                            ->formatStateUsing(fn ($state) => sn_money()->format($state)),
                        Infolists\Components\TextEntry::make('status')
                            ->label(__('sn-pay::pay.column.status'))
                            ->badge(),
                        Infolists\Components\TextEntry::make('remark')
                            ->label(__('sn-pay::pay.column.remark'))
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('failed_reason')
                            ->label(__('sn-pay::pay.column.failed_reason'))
                            ->placeholder('—'),
                        Infolists\Components\TextEntry::make('created_at')
                            ->label(__('sn-pay::pay.column.created_at')),
                    ])
                    ->columns(6)
                    ->columnSpanFull(),
            ]),
        ]);
    }

    protected static function money(string $name): Infolists\Components\TextEntry
    {
        return Infolists\Components\TextEntry::make($name)
            ->label(__('sn-pay::pay.column.' . $name))
            ->formatStateUsing(fn ($state) => $state === null ? null : sn_money()->format($state))
            ->placeholder('—');
    }
}
