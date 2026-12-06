<?php

namespace Wsmallnews\Pay\Filament\Resources\Refunds\Schemas;

use Filament\Infolists;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Phiki\Grammar\Grammar;
use Wsmallnews\Pay\Filament\Support\ChannelLabels;

class RefundInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make(__('sn-pay::pay.infolist.refund'))->columns(3)->schema([
                Infolists\Components\TextEntry::make('refund_sn')
                    ->label(__('sn-pay::pay.column.refund_sn'))
                    ->copyable(),
                Infolists\Components\TextEntry::make('status')
                    ->label(__('sn-pay::pay.column.status'))
                    ->badge(),
                Infolists\Components\TextEntry::make('payRecord.pay_sn')
                    ->label(__('sn-pay::pay.column.pay_sn'))
                    ->copyable(),

                Infolists\Components\TextEntry::make('refundable')
                    ->label(__('sn-pay::pay.column.refundable'))
                    ->state(fn ($record) => "{$record->refundable_type}#{$record->refundable_id}"),
                Infolists\Components\TextEntry::make('channel')
                    ->label(__('sn-pay::pay.column.channel'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => ChannelLabels::channelLabel($state))
                    ->color(fn ($state) => ChannelLabels::channelColor($state)),
                Infolists\Components\TextEntry::make('pay_method')
                    ->label(__('sn-pay::pay.column.pay_method'))
                    ->formatStateUsing(fn ($state, $record) => ChannelLabels::methodLabel($record->channel, $state)),

                Infolists\Components\TextEntry::make('account')
                    ->label(__('sn-pay::pay.column.account')),
                Infolists\Components\TextEntry::make('currency')
                    ->label(__('sn-pay::pay.column.currency')),
                Infolists\Components\TextEntry::make('refund_type')
                    ->label(__('sn-pay::pay.column.refund_type')),

                static::money('refund_fee'),
                static::money('real_refund_fee'),
                Infolists\Components\TextEntry::make('transaction_id')
                    ->label(__('sn-pay::pay.column.transaction_id'))
                    ->copyable()
                    ->placeholder('—'),

                Infolists\Components\TextEntry::make('remark')
                    ->label(__('sn-pay::pay.column.remark'))
                    ->placeholder('—'),
                Infolists\Components\TextEntry::make('failed_reason')
                    ->label(__('sn-pay::pay.column.failed_reason'))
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
