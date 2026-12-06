<?php

namespace Wsmallnews\Pay\Channels;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Money\Money;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;
use Wsmallnews\Pay\Contracts\PayConfigProvider;
use Wsmallnews\Pay\Data\ChannelReceipt;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\PayMethod;
use Wsmallnews\Pay\Enums\ReceiptKind;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Yansongda\Artful\Exception\Exception as SdkException;
use Yansongda\Pay\Pay as YansongdaPay;

/**
 * WeChat Pay through yansongda/pay. It settles in CNY only and counts in fen, so every amount
 * on the wire is an integer of minor units.
 */
class WechatChannel extends YansongdaChannel
{
    protected function code(): string
    {
        return 'wechat';
    }

    protected function driver(): string
    {
        return 'wechat';
    }

    protected function currencies(): array
    {
        return ['CNY'];
    }

    public function getMethods(): array
    {
        return array_map(
            fn (PayMethod $method) => $method->value,
            [PayMethod::Mp, PayMethod::Mini, PayMethod::App, PayMethod::H5, PayMethod::Scan],
        );
    }

    public function getIcon(): ?BackedEnum
    {
        return Heroicon::OutlinedChatBubbleLeftRight;
    }

    public function getColor(): string
    {
        return 'success';
    }

    public function notifyResponse(bool $success): Response
    {
        return $success ? $this->acknowledge() : response('{"code":"FAIL","message":"失败"}', 500, [
            'Content-Type' => 'application/json',
        ]);
    }

    protected function order(PayRecord $record, PayMethod $method, array $extra): array
    {
        $order = [
            'out_trade_no' => $record->pay_sn,
            'description' => mb_substr((string) $record->title, 0, 127),
            'notify_url' => $this->notifyUrl($record),
            'amount' => [
                'total' => sn_money()->minor($record->pay_fee),
                'currency' => $record->currency,
            ],
            'time_expire' => $record->expired_at?->format('Y-m-d\TH:i:sP'),
            '_type' => $this->terminal($method),
        ];

        // An order paid inside WeChat itself is bound to the payer's openid of that terminal.
        if ($method === PayMethod::Mp || $method === PayMethod::Mini) {
            $field = $this->serviceProvider($record) ? 'sub_openid' : 'openid';

            $order['payer'] = [$field => $extra['openid'] ?? throw new PayException(
                "Wechat [{$method->value}] needs the payer's openid in the checkout's with(['openid' => ...]).",
            )];
        }

        if ($method === PayMethod::H5) {
            $order['scene_info'] = [
                'payer_client_ip' => $extra['client_ip'] ?? request()->ip(),
                'h5_info' => ['type' => 'Wap'],
            ];
        }

        return $order;
    }

    protected function refundOrder(Refund $refund, PayRecord $record): array
    {
        return [
            'out_trade_no' => $record->pay_sn,
            'out_refund_no' => $refund->refund_sn,
            'notify_url' => $this->notifyUrl($record),
            'amount' => [
                'refund' => sn_money()->minor($refund->refund_fee),
                'total' => sn_money()->minor($record->pay_fee),
                'currency' => $refund->currency,
            ],
            'reason' => mb_substr((string) ($refund->remark ?: '订单退款'), 0, 80),
            '_action' => $this->terminal(PayMethod::tryFrom($refund->pay_method)),
        ];
    }

    protected function queryOrder(PayRecord $record): array
    {
        return ['out_trade_no' => $record->pay_sn, '_action' => $this->terminal(PayMethod::tryFrom($record->pay_method))];
    }

    protected function closeOrder(PayRecord $record): array
    {
        return $this->queryOrder($record);
    }

    protected function refundQueryOrder(Refund $refund): array
    {
        return [
            'out_refund_no' => $refund->refund_sn,
            '_action' => $this->terminal(PayMethod::tryFrom($refund->pay_method)),
        ];
    }

    protected function paymentReceipt(array $answer): ChannelReceipt
    {
        return new ChannelReceipt(
            kind: ReceiptKind::Payment,
            state: $this->state((string) ($answer['trade_state'] ?? '')),
            reference: (string) ($answer['out_trade_no'] ?? ''),
            amount: $this->amount($answer['amount']['total'] ?? null, $answer['amount']['currency'] ?? null),
            transactionId: isset($answer['transaction_id']) ? (string) $answer['transaction_id'] : null,
            occurredAt: $this->moment($answer['success_time'] ?? null),
            buyer: $answer['payer']['openid'] ?? ($answer['payer']['sub_openid'] ?? null),
            raw: $answer,
        );
    }

    protected function refundReceipt(Refund $refund, array $answer): ChannelReceipt
    {
        return $this->refunded($answer['out_refund_no'] ?? null, $answer, $refund->refund_sn);
    }

    /**
     * @param  string|null  $reference  The refund's number as WeChat echoes it
     * @param  string|null  $fallback  What to call the refund when WeChat did not echo it
     */
    protected function refunded(?string $reference, array $answer, ?string $fallback = null): ChannelReceipt
    {
        $status = (string) ($answer['status'] ?? $answer['refund_status'] ?? '');

        return new ChannelReceipt(
            kind: ReceiptKind::Refund,
            state: match ($status) {
                'SUCCESS' => ChannelState::Succeeded,
                'PROCESSING' => ChannelState::Pending,
                'CLOSED', 'ABNORMAL' => ChannelState::Failed,
                default => throw new PayException("Wechat refund status [{$status}] is not handled."),
            },
            reference: (string) ($reference ?? $fallback),
            amount: $this->amount($answer['amount']['refund'] ?? null, $answer['amount']['currency'] ?? null),
            transactionId: isset($answer['refund_id']) ? (string) $answer['refund_id'] : null,
            occurredAt: $this->moment($answer['success_time'] ?? null),
            raw: $answer,
        );
    }

    protected function notifyReceipt(array $notify): ChannelReceipt
    {
        return match ($event = (string) ($notify['event_type'] ?? '')) {
            'TRANSACTION.SUCCESS' => $this->paymentReceipt($notify['resource'] ?? []),
            'REFUND.SUCCESS', 'REFUND.CLOSED', 'REFUND.ABNORMAL' => $this->refunded(
                $notify['resource']['out_refund_no'] ?? null,
                $notify['resource'] ?? [],
            ),
            default => throw new PayException("Wechat notification [{$event}] is not handled."),
        };
    }

    protected function isUnknownOrder(SdkException $exception): bool
    {
        $extra = $exception->extra;

        // "ORDER_NOT_EXIST": the payer never reached the cashier page.
        return $extra instanceof ResponseInterface
            && (json_decode((string) $extra->getBody(), true)['code'] ?? '') === 'ORDER_NOT_EXIST';
    }

    protected function credentials(array $credentials): array
    {
        $credentials['mode'] = (int) ($credentials['mode'] ?? YansongdaPay::MODE_NORMAL);

        // The SDK reads the app id by terminal ("mini_app_id", "native_app_id", ...).
        foreach (['mp', 'mini', 'app', 'h5', 'native'] as $terminal) {
            $credentials["{$terminal}_app_id"] ??= $credentials['app_id'] ?? '';
            $credentials["sub_{$terminal}_app_id"] ??= $credentials['sub_app_id'] ?? '';
        }

        foreach (['mch_secret_cert', 'mch_public_cert_path'] as $field) {
            $credentials[$field] = $this->certificate($credentials[$field] ?? null);
        }

        return $credentials;
    }

    /** The SDK's name of the terminal; null is its default, the official account. */
    protected function terminal(?PayMethod $method): ?string
    {
        return match ($method) {
            PayMethod::Mini => 'mini',
            PayMethod::App => 'app',
            PayMethod::H5 => 'h5',
            PayMethod::Scan => 'native',
            default => null,
        };
    }

    protected function state(string $tradeState): ChannelState
    {
        return match ($tradeState) {
            'SUCCESS' => ChannelState::Succeeded,
            'NOTPAY', 'USERPAYING' => ChannelState::Pending,
            // REFUND: it was paid and returned at WeChat itself, so it ended without money here.
            'CLOSED', 'REVOKED', 'PAYERROR', 'REFUND' => ChannelState::Closed,
            default => throw new PayException("Wechat trade state [{$tradeState}] is not handled."),
        };
    }

    protected function amount(mixed $minor, ?string $currency): Money
    {
        return sn_money()->fromMinor((int) $minor, $currency ?? 'CNY');
    }

    protected function notifyUrl(PayRecord $record): string
    {
        return route('sn-pay.notify', ['channel' => $this->code(), 'account' => $record->account]);
    }

    protected function serviceProvider(PayRecord $record): bool
    {
        $credentials = app(PayConfigProvider::class)->credentials($this->code(), $record->account);

        return (int) ($credentials['mode'] ?? 0) === YansongdaPay::MODE_SERVICE;
    }
}
