<?php

namespace Wsmallnews\Pay\Channels;

use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\ServerRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Money\Money;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;
use Wsmallnews\Pay\Contracts\RemoteChannel;
use Wsmallnews\Pay\Data\ChannelReceipt;
use Wsmallnews\Pay\Enums\ChannelState;
use Wsmallnews\Pay\Enums\PayMethod;
use Wsmallnews\Pay\Enums\ReceiptKind;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Pay\Support\YansongdaSdk;
use Yansongda\Artful\Exception\Exception as SdkException;

/**
 * A channel carried by yansongda/pay. A provider names its driver and the shape of its orders;
 * the calls, the merchant account they run under and the errors they raise are handled here once.
 */
abstract class YansongdaChannel extends BaseChannel implements RemoteChannel
{
    abstract protected function driver(): string;

    /** ISO codes the provider settles in. */
    abstract protected function currencies(): array;

    /** Parameters of the channel order. */
    abstract protected function order(PayRecord $record, PayMethod $method, array $extra): array;

    /** Parameters of the refund request. */
    abstract protected function refundOrder(Refund $refund, PayRecord $record): array;

    /** The payment as the provider reports it, the same way by query and by notification. */
    abstract protected function paymentReceipt(array $answer): ChannelReceipt;

    abstract protected function refundReceipt(Refund $refund, array $answer): ChannelReceipt;

    /** The receipt of a verified notification, which is about a payment or about a refund. */
    abstract protected function notifyReceipt(array $notify): ChannelReceipt;

    /** Whether the provider answered that it never opened this order. */
    abstract protected function isUnknownOrder(SdkException $exception): bool;

    public function supports(Money $amount, string $method): bool
    {
        return parent::supports($amount, $method)
            && in_array($amount->getCurrency()->getCode(), $this->currencies(), true);
    }

    /** What the client needs to finish the payment: an array, or the page a browser must post. */
    public function prepay(PayRecord $record, array $extra): mixed
    {
        $method = PayMethod::tryFrom($record->pay_method)
            ?? throw new PayException("Pay method [{$record->pay_method}] does not exist.");

        $answer = $this->call($this->endpoint($method), $this->order($record, $method, $extra), $record->account);

        if ($answer instanceof Collection) {
            return $answer->all();
        }

        return $answer instanceof ResponseInterface ? (string) $answer->getBody() : $answer;
    }

    public function query(PayRecord $record): ChannelReceipt
    {
        try {
            $answer = $this->ask('query', $this->queryOrder($record), $record->account);
        } catch (PayException $e) {
            // An order the payer never reached was never opened at the provider: it ended without money.
            if ($e->getPrevious() instanceof SdkException && $this->isUnknownOrder($e->getPrevious())) {
                return new ChannelReceipt(ReceiptKind::Payment, ChannelState::Closed, $record->pay_sn, $this->zero($record->pay_fee));
            }

            throw $e;
        }

        return $this->paymentReceipt($answer);
    }

    public function close(PayRecord $record): void
    {
        $this->call('close', $this->closeOrder($record), $record->account);
    }

    public function refund(Refund $refund): ChannelReceipt
    {
        $record = $refund->payRecord()->first()
            ?? throw new PayException("Refund [{$refund->refund_sn}] has no pay record.");

        $answer = $this->ask('refund', $this->refundOrder($refund, $record), $refund->account);

        return $this->refundReceipt($refund, $answer);
    }

    public function queryRefund(Refund $refund): ChannelReceipt
    {
        return $this->refundReceipt($refund, $this->ask('query', $this->refundQueryOrder($refund), $refund->account));
    }

    public function verifyNotify(Request $request, string $account): ChannelReceipt
    {
        return $this->notifyReceipt(
            $this->sdk()->callback($this->driver(), $account, $this->notifyRequest($request))->all(),
        );
    }

    /** The SDK shortcut that runs the method; a provider whose shortcuts differ says so. */
    protected function endpoint(PayMethod $method): string
    {
        return $method->value;
    }

    protected function queryOrder(PayRecord $record): array
    {
        return ['out_trade_no' => $record->pay_sn];
    }

    protected function closeOrder(PayRecord $record): array
    {
        return ['out_trade_no' => $record->pay_sn];
    }

    protected function refundQueryOrder(Refund $refund): array
    {
        return ['out_refund_no' => $refund->refund_sn];
    }

    /** What the SDK reads a notification from: the request as the application received it. */
    protected function notifyRequest(Request $request): ServerRequest | array
    {
        return new ServerRequest(
            $request->getMethod(),
            $request->getUri(),
            $request->headers->all(),
            $request->getContent(),
        );
    }

    /** The stored parameters of an account, in the SDK's shape. */
    protected function credentials(array $credentials): array
    {
        return $credentials;
    }

    /** Run one SDK call under the account; the SDK's own words are kept, only labelled. */
    protected function call(string $shortcut, array $order, string $account): mixed
    {
        $this->sdk()->account($this->driver(), $account, $this->credentials(...));

        try {
            return $this->sdk()->call($this->driver(), $shortcut, ['_config' => $account] + $order);
        } catch (SdkException $e) {
            throw new PayException(
                "{$this->driver()} {$shortcut} failed: {$this->reason($e)}",
                previous: $e,
            );
        }
    }

    /** @return array<string, mixed> */
    protected function ask(string $shortcut, array $order, string $account): array
    {
        $answer = $this->call($shortcut, $order, $account);

        if (! $answer instanceof Collection) {
            throw new PayException("{$this->driver()} {$shortcut} returned no answer.");
        }

        return $answer->all();
    }

    /** Why the SDK refused, in the provider's own words when it gave them. */
    protected function reason(SdkException $exception): string
    {
        $extra = $exception->extra;

        if ($extra instanceof ResponseInterface) {
            $body = json_decode((string) $extra->getBody(), true);

            if (is_array($body) && isset($body['message'])) {
                return (string) $body['message'];
            }
        }

        if ($extra instanceof Collection) {
            return (string) ($extra->get('sub_msg') ?? $extra->get('msg') ?? $exception->getMessage());
        }

        return $exception->getMessage();
    }

    /** A relative path to a .pem or .crt file is kept under storage/app/private. */
    protected function certificate(?string $value): ?string
    {
        if ($value === null || $value === '' || ! preg_match('/\.(pem|crt)$/i', $value)) {
            return $value;
        }

        if (! str_starts_with($value, DIRECTORY_SEPARATOR) && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $value)) {
            return storage_path('app/private') . DIRECTORY_SEPARATOR . ltrim($value, '/\\');
        }

        return $value;
    }

    protected function moment(?string $value, ?string $timezone = null): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        // A time the provider writes without a zone is its own local time.
        return $timezone === null
            ? CarbonImmutable::parse($value)
            : CarbonImmutable::parse($value, $timezone)->setTimezone(config('app.timezone'));
    }

    /** The SDK's acknowledgement, as the answer the provider's server receives. */
    protected function acknowledge(): Response
    {
        $response = $this->sdk()->acknowledge($this->driver());

        return new Response((string) $response->getBody(), $response->getStatusCode(), $response->getHeaders());
    }

    protected function zero(Money $money): Money
    {
        return sn_money()->fromMinor(0, $money->getCurrency()->getCode());
    }

    protected function sdk(): YansongdaSdk
    {
        return app(YansongdaSdk::class);
    }
}
