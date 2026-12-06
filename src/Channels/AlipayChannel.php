<?php

namespace Wsmallnews\Pay\Channels;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\Request;
use Money\Money;
use Symfony\Component\HttpFoundation\Response;
use Wsmallnews\Pay\Data\ChannelReceipt;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\PayMethod;
use Wsmallnews\Pay\Enums\ReceiptKind;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Yansongda\Artful\Exception\Exception as SdkException;
use Yansongda\Supports\Collection;

/**
 * Alipay through yansongda/pay. It settles in CNY only and writes amounts as decimal yuan.
 * A refund is answered at once, so it never arrives by notification.
 */
class AlipayChannel extends YansongdaChannel
{
    protected function code(): string
    {
        return 'alipay';
    }

    protected function driver(): string
    {
        return 'alipay';
    }

    protected function currencies(): array
    {
        return ['CNY'];
    }

    public function getMethods(): array
    {
        return array_map(
            fn (PayMethod $method) => $method->value,
            [PayMethod::Web, PayMethod::Wap, PayMethod::App, PayMethod::Scan],
        );
    }

    public function getIcon(): ?BackedEnum
    {
        return Heroicon::OutlinedBuildingLibrary;
    }

    public function notifyResponse(bool $success): Response
    {
        return response($success ? 'success' : 'fail');
    }

    /** The SDK names "h5" what pay names the mobile site. */
    protected function endpoint(PayMethod $method): string
    {
        return $method === PayMethod::Wap ? 'h5' : $method->value;
    }

    protected function order(PayRecord $record, PayMethod $method, array $extra): array
    {
        $order = [
            'out_trade_no' => $record->pay_sn,
            'total_amount' => sn_money()->decimal($record->pay_fee),
            'subject' => mb_substr((string) $record->title, 0, 256),
            'notify_url' => $this->notifyUrl($record),
            // The SDK takes whole minutes, rounded up: the order must not end at the channel before it ends here.
            'timeout_express' => max(1, (int) ceil(now()->diffInMinutes($record->expired_at, false))),
        ];

        if (in_array($method, [PayMethod::Web, PayMethod::Wap], true) && isset($extra['return_url'])) {
            $order['return_url'] = $extra['return_url'];
        }

        return $order;
    }

    protected function refundOrder(Refund $refund, PayRecord $record): array
    {
        return [
            'out_trade_no' => $record->pay_sn,
            'out_request_no' => $refund->refund_sn,
            'refund_amount' => sn_money()->decimal($refund->refund_fee),
            'refund_reason' => mb_substr((string) ($refund->remark ?: '订单退款'), 0, 256),
        ];
    }

    protected function refundQueryOrder(Refund $refund): array
    {
        return ['out_trade_no' => $refund->payRecord()->first()?->pay_sn, 'out_request_no' => $refund->refund_sn];
    }

    protected function notifyRequest(Request $request): array
    {
        // Alipay posts form fields; the SDK verifies the very map it receives.
        return $request->isMethod('GET') ? $request->query->all() : $request->request->all();
    }

    protected function paymentReceipt(array $answer): ChannelReceipt
    {
        $status = (string) ($answer['trade_status'] ?? '');

        return new ChannelReceipt(
            kind: ReceiptKind::Payment,
            state: match ($status) {
                'TRADE_SUCCESS', 'TRADE_FINISHED' => ChannelState::Succeeded,
                'WAIT_BUYER_PAY' => ChannelState::Pending,
                'TRADE_CLOSED' => ChannelState::Closed,
                default => throw new PayException("Alipay trade status [{$status}] is not handled."),
            },
            reference: (string) ($answer['out_trade_no'] ?? ''),
            amount: $this->amount($answer['total_amount'] ?? null),
            transactionId: isset($answer['trade_no']) ? (string) $answer['trade_no'] : null,
            occurredAt: $this->moment($answer['gmt_payment'] ?? null, 'Asia/Shanghai'),
            buyer: $answer['buyer_user_id'] ?? null,
            raw: $answer,
        );
    }

    /** Alipay's answer carries no refund number, and "fund_change" tells whether money moved. */
    protected function refundReceipt(Refund $refund, array $answer): ChannelReceipt
    {
        $refunded = ($answer['fund_change'] ?? '') === 'Y' || ($answer['refund_status'] ?? '') === 'REFUND_SUCCESS';

        return new ChannelReceipt(
            kind: ReceiptKind::Refund,
            state: $refunded ? ChannelState::Succeeded : ChannelState::Failed,
            reference: $refund->refund_sn,
            amount: isset($answer['refund_fee']) ? $this->amount($answer['refund_fee']) : $refund->refund_fee,
            transactionId: isset($answer['trade_no']) ? (string) $answer['trade_no'] : null,
            occurredAt: $this->moment($answer['gmt_refund_pay'] ?? null, 'Asia/Shanghai'),
            raw: $answer,
        );
    }

    protected function notifyReceipt(array $notify): ChannelReceipt
    {
        return $this->paymentReceipt($notify);
    }

    protected function isUnknownOrder(SdkException $exception): bool
    {
        $extra = $exception->extra;

        if (! $extra instanceof Collection) {
            return false;
        }

        // "ACQ.TRADE_NOT_EXIST": the payer never reached the cashier page.
        return ($extra->get('error_response')['sub_code'] ?? null) === 'ACQ.TRADE_NOT_EXIST'
            || $extra->get('sub_code') === 'ACQ.TRADE_NOT_EXIST';
    }

    protected function credentials(array $credentials): array
    {
        $credentials['mode'] = (int) ($credentials['mode'] ?? 0);

        foreach (['app_public_cert_path', 'alipay_public_cert_path', 'alipay_root_cert_path'] as $field) {
            $credentials[$field] = $this->certificate($credentials[$field] ?? null);
        }

        return $credentials;
    }

    protected function amount(mixed $yuan): Money
    {
        return sn_money()->fromDecimal((string) ($yuan ?: '0'), 'CNY');
    }

    protected function notifyUrl(PayRecord $record): string
    {
        return route('sn-pay.notify', ['channel' => $this->code(), 'account' => $record->account]);
    }
}
