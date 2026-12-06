<?php

namespace Wsmallnews\Pay\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Money\Money;
use Throwable;
use Wsmallnews\Pay\Contracts\Channel;
use Wsmallnews\Pay\Contracts\LocalChannel;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Contracts\PayConfigProvider;
use Wsmallnews\Pay\Contracts\RemoteChannel;
use Wsmallnews\Pay\Data\PaymentResult;
use Wsmallnews\Pay\Enums\CloseReason;
use Wsmallnews\Pay\Enums\PayableStatus;
use Wsmallnews\Pay\Enums\PayStatus;
use Wsmallnews\Pay\Exceptions\PayException;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Services\Concerns\LocksPaymentRows;
use Wsmallnews\Pay\Support\Utils;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;
use Wsmallnews\Support\Features\Site\SiteContext;

/**
 * One payment attempt for a document, started with Pay::checkout(). A new one is made for every
 * call: what was chosen lives on the object only. The attempt is stored in a transaction and
 * a remote channel is called after it, so a slow gateway never holds a row lock.
 */
class CheckoutRequest
{
    use LocksPaymentRows;

    protected ?string $channel = null;

    protected ?string $method = null;

    /** @var array Channel-specific parameters: openid, client ip, return url, ... */
    protected array $extra = [];

    public function __construct(
        protected Payable $payable,
        protected ?HasSnIdentifiable $payer,
        protected Ledger $ledger,
        protected PaymentSettler $settler,
        protected ChannelRegistry $channels,
    ) {}

    public function via(string $channel, string $method): static
    {
        $this->channel = $channel;
        $this->method = $method;

        return $this;
    }

    /** @param array $extra Channel-specific parameters: openid, client ip, return url, ... */
    public function with(array $extra): static
    {
        $this->extra = $extra;

        return $this;
    }

    /**
     * Charge the document. A local channel settles inside the call; a remote one returns what
     * the client needs to finish the payment at the channel.
     *
     * @param  Money|null  $amount  Part of what is left to collect; null asks for all of it.
     *
     * @throws PayException
     * @throws Throwable
     */
    public function pay(?Money $amount = null): PaymentResult
    {
        app(SiteContext::class)->assertWritable();

        $channel = $this->channels->get(
            $this->channel ?? throw new PayException('Choose a channel with via() before pay().'),
        );

        $method = $this->method ?? throw new PayException('Choose a payment method with via() before pay().');

        if (! $channel instanceof LocalChannel && ! $channel instanceof RemoteChannel) {
            throw new PayException("Pay channel [{$channel->getChannel()}] moves money neither locally nor remotely.");
        }

        $record = DB::transaction(function () use ($channel, $method, $amount): PayRecord {
            /** @var Payable&Model $document */
            $document = $this->payable;

            $payable = $this->lockPayable($document->getMorphClass(), $document->getKey())
                ?? throw new PayException(__('sn-pay::pay.errors.payable_missing'));

            $amount ??= $this->ledger->remaining($payable);
            $this->assertAmount($payable, $amount, $channel);
            $this->assertMethod($channel, $amount, $method);

            // One attempt waits at a time: the older ones stop being payable.
            $this->settler->supersede($payable);

            $record = $this->createRecord($payable, $channel, $method, $amount);

            if ($channel instanceof LocalChannel) {
                $this->settler->capture($record, $payable, $channel);
            }

            return $record;
        });

        if ($channel instanceof LocalChannel) {
            return new PaymentResult($record, pending: false);
        }

        try {
            $payload = $channel->prepay($record, $this->extra);
        } catch (Throwable $e) {
            Log::channel(config('sn-pay.logger'))->error(
                "pay prepay failed: pay_sn [{$record->pay_sn}], channel [{$record->channel}], method [{$record->pay_method}].",
                ['exception' => $e],
            );

            $this->settler->close($record, CloseReason::PrepayFailed);

            throw new PayException(__('sn-pay::pay.errors.prepay_failed'), previous: $e);
        }

        // From here the channel holds an order that must be closed when the attempt ends without money.
        $record->channel_data = ['prepaid' => true];
        $record->save();

        return new PaymentResult($record, pending: true, payload: $payload);
    }

    protected function assertAmount(Payable $payable, Money $amount, Channel $channel): void
    {
        if ($payable->getPayableStatus() !== PayableStatus::Pending) {
            throw new PayException(__('sn-pay::pay.errors.payable_not_pending'));
        }

        if (! $amount->isPositive()) {
            throw new PayException(__('sn-pay::pay.errors.invalid_amount'));
        }

        $total = $payable->getPayableAmount();

        if (! $amount->getCurrency()->equals($total->getCurrency())) {
            throw new PayException(__('sn-pay::pay.errors.currency_mismatch', [
                'currency' => $total->getCurrency()->getCode(),
            ]));
        }

        if ($amount->greaterThan($this->ledger->remaining($payable))) {
            throw new PayException(__('sn-pay::pay.errors.exceeds_remaining'));
        }
    }

    protected function assertMethod(Channel $channel, Money $amount, string $method): void
    {
        if (! $channel->supports($amount, $method)) {
            throw new PayException(__('sn-pay::pay.errors.unsupported_method'));
        }

        $reason = $channel->unavailableReason($this->payer, $amount, $method);

        if ($reason !== null) {
            throw new PayException($reason);
        }
    }

    protected function createRecord(Payable $payable, Channel $channel, string $method, Money $amount): PayRecord
    {
        /** @var Payable&Model $payable */
        /** @var HasSnIdentifiable&Model|null $payer */
        $payer = $this->payer;
        $scopeable = $payable->getScopeable();

        /** @var PayRecord $record */
        $record = Utils::getPayRecordModel()::query()->create([
            'team_id' => $payable->getTenantId(),
            'scope_type' => $scopeable['scope_type'] ?? null,
            'scope_id' => $scopeable['scope_id'] ?? 0,
            'pay_sn' => get_sn($payer?->getSnId() ?: 0, 'P'),
            'payer_type' => $payer?->getMorphClass(),
            'payer_id' => $payer?->getKey(),
            'payable_type' => $payable->getMorphClass(),
            'payable_id' => $payable->getKey(),
            'payable_no' => mb_substr($payable->getPayableNo(), 0, 60),
            'title' => mb_substr($payable->getPayableTitle(), 0, 128),
            'channel' => $channel->getChannel(),
            'pay_method' => $method,
            'account' => app(PayConfigProvider::class)->accountFor($payable, $channel->getChannel()),
            'currency' => $amount->getCurrency()->getCode(),
            'pay_fee' => $amount,
            'real_fee' => 0,
            'refunded_fee' => 0,
            'status' => PayStatus::Pending,
            'expired_at' => $this->deadline($payable),
        ]);

        return $record;
    }

    /** When the attempt stops taking money: the document's own expiry when it comes first. */
    protected function deadline(Payable $payable): CarbonImmutable
    {
        $deadline = CarbonImmutable::now()->addMinutes((int) config('sn-pay.pending_minutes', 120));
        $expiresAt = $payable->getPayableExpiredAt();

        return $expiresAt !== null && $expiresAt->isBefore($deadline) ? $expiresAt : $deadline;
    }
}
