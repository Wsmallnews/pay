# Wsmallnews Pay

[![Latest Version on Packagist](https://img.shields.io/packagist/v/wsmallnews/pay.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/pay)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/wsmallnews/pay/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/wsmallnews/pay/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/wsmallnews/pay/fix-php-code-styling.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/wsmallnews/pay/actions?query=workflow%3A"Fix+PHP+code+styling"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/d/wsmallnews/pay.svg?style=flat-square)](https://packagist.org/packages/wsmallnews/pay)

Payment package of the Wsmallnews ecosystem. It collects and returns money for any document that implements its `Payable` contract: an order, a wallet recharge, a renewal, anything with an amount. The document is the only source of that amount and of its currency; pay never converts or re-prices it.

Channels ride on [yansongda/pay](https://pay.yansongda.cn/) (WeChat Pay, Alipay). A channel yansongda does not carry is plugged in with `Pay::extend()`, and balances inside the system (points, credit) through a `BalanceProvider`.

## Features

- **Document-driven**: implement `Payable`, pay the rest with `Pay::checkout()`.
- **Channels**: WeChat Pay (`mp`, `mini`, `h5`, `app`, `scan`) and Alipay (`web`, `wap`, `app`, `scan`) through yansongda/pay, each with several merchant accounts; the `wallet` channel through a bound `BalanceProvider`; anything else through `Pay::extend()`.
- **One attempt at a time**: a new attempt closes the older pending ones, at the channel too. A late "paid" report on a closed attempt is still settled, so no money that moved is ever lost.
- **Settled from rows**: notifications are verified, matched to the record they were issued for and settled under row locks, with no site or tenant context needed. A scheduled sync asks the channels about everything still open.
- **Stranded payments**: money that arrives for a document that cannot take it is flagged and returned through the same channel.
- **Refunds**: planned across the payments of a document, reserved before the channel is asked, finalised by notification or sync.
- **Panel and cashier**: read-only payment record and refund resources (`PayBundle`), and a payment method tile component (`PayMethods`).

## Installation

```bash
composer require wsmallnews/pay
php artisan sn-pay:install
```

The install command publishes the config and the migrations and offers to run them. By hand:

```bash
php artisan vendor:publish --tag="sn-pay-config"
php artisan vendor:publish --tag="sn-pay-migrations"
php artisan migrate
```

## Configuration

Everything lives in `config/sn-pay.php`:

| Key | Default | Meaning |
|---|---|---|
| `channels.wechat.enabled` / `channels.alipay.enabled` | `false` | Switch of a channel |
| `channels.*.methods` | all | Payment methods the channel may offer |
| `channels.*.accounts` | `default` | Merchant accounts, keyed by the reference kept on each record; the value is what yansongda/pay expects |
| `channels.wallet` | enabled | The wallet channel; exists where a `BalanceProvider` is bound |
| `default_account` | `default` | Account a payment is charged under |
| `pending_minutes` | `120` | How long an attempt waits for the channel; the document's own expiry wins when it comes first |
| `stranded.auto_refund` | `true` | Return stranded money by the same channel; a mismatching amount is never returned automatically |
| `sync.schedule` / `sync.frequency` / `sync.delay` | `true` / `everyMinute` / `5` | Reconciliation with the channels |
| `route_prefix` | `pay` | Notification URL prefix: `POST {prefix}/notify/{channel}/{account}` |
| `logger` | app log | Channel of the payment log |

A certificate path ending in `.pem` or `.crt` that is relative is read from `storage/app/private`. The SDK's own log is off by default (`sdk_logger`).

Where switches and accounts have to come from somewhere else (an account per tenant, kept in the database), implement `Wsmallnews\Pay\Contracts\PayConfigProvider` and bind it in the container; the default reads the file.

## Making a document payable

Implement `Wsmallnews\Pay\Contracts\Payable` and add the `HasPayments` trait for the relations:

```php
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Models\Concerns\HasPayments;

class Order extends Model implements Payable
{
    use HasPayments;

    public function getPayableNo(): string { return $this->order_sn; }
    public function getPayableTitle(): string { return "Order {$this->order_sn}"; }
    public function getPayableAmount(): Money { return $this->pay_fee; }   // final currency, frozen
    public function getPayableExpiredAt(): ?CarbonImmutable { return null; }
    public function getPayableStatus(): PayableStatus { /* Pending, Paid or Closed */ }
    public function getScopeable(): array { return ['scope_type' => $this->scope_type, 'scope_id' => $this->scope_id]; }
    public function getTenantId(): int | string | null { return $this->team_id; }
}
```

Two hooks are called on it, inside the transaction that marks the payment record paid or the refund succeeded, with the row locked. Keep them idempotent and database-only; anything slow belongs in a listener of the after-commit events.

```php
public function acceptPayment(PayRecord $record, PaymentApplied $payment): void
{
    // $payment->amount is the document total, $payment->received everything collected so far.
    $this->remain_pay_fee = $payment->amount->subtract($payment->received);
    $this->save();
}

public function acceptRefund(Refund $refund, RefundApplied $state): void
{
    // $state->isFullyRefunded() tells whether everything collected has been returned;
    // $state->stranded marks a return of money the document never took.
}
```

## Starting a payment

```php
use Wsmallnews\Pay\Facades\Pay;

// What the payer may choose: an array of "channel:method" tiles with label, icon and availability.
$options = Pay::options($order, $member);

$result = Pay::checkout($order, $member)
    ->via('wechat', 'scan')          // channel, method
    ->with(['return_url' => '...'])  // optional channel parameters
    ->pay();                         // pay($amount) collects part of what is left

$result->isPaid();    // true at once for the wallet channel
$result->pending;     // true while the channel has not reported the money
$result->payload;     // what the client needs to finish the payment (QR value, form, ...)
$result->record;      // the PayRecord
```

`with()` carries what the terminal needs: `openid` (WeChat `mp` / `mini`, required), `client_ip` (WeChat `h5`), `return_url` (Alipay `web` / `wap`). A checkout that cannot start throws a `PayException` whose message is translated for the payer (amount left, currency, balance, ...). Starting a payment requires a writable site context.

## Refunds

```php
$result = Pay::refund($order)->amount($money)->reason('Returned')->submit();

Pay::refund($order);             // everything that can still be returned
Pay::refund($payRecord);         // one payment record, or a stranded payment
$result->isCompleted();          // every refund is final and succeeded
$result->isPending();            // at least one is still with the channel
$result->failed();               // the refused ones
```

The amount is spread over the payments of the document, refunded through the channel each one came from. What is planned is reserved until the channel decides, so a repeated request cannot return more than was collected.

## Notifications

One URL serves every channel and account: `POST {route_prefix}/notify/{channel}/{account}`, named `sn-pay.notify`. The built-in channels send it themselves as `notify_url`. It must be reachable from the internet and carries no session or CSRF middleware; a notification is matched by the number it carries and by the account it was issued under. Point the merchant consoles at `route('sn-pay.notify', ['channel' => 'wechat', 'account' => 'default'])`.

## Events

All are dispatched after the transaction committed.

| Event | When | Payload |
|---|---|---|
| `PaySucceeded` | one payment record was applied to its document | `record`, `payable` |
| `PayClosed` | a pending attempt ended without money | `record`, `reason` (superseded, expired, prepay failed, channel closed) |
| `PayStranded` | money arrived for a document that could not take it | `record`, `payable`, `reason` |
| `RefundSucceeded` | a refund was returned | `refund`, `state` (`RefundApplied`) |
| `RefundFailed` | the channel refused a refund | `refund`, `reason` |

`PaySucceeded` is about one record, not about the document being paid: several records may pay one document. Whether it is settled is `$payment->fulfilled`, announced by the document itself in `acceptPayment()`.

## Reconciliation

```bash
php artisan sn-pay:sync
```

Asks every channel about the attempts and refunds still open here, and closes at the channel the attempts that expired. It reads rows only, so it needs no site context; with `sync.schedule` on it runs every minute.

## Adding a channel

A provider that yansongda/pay carries: extend `YansongdaChannel` and describe what differs.

```php
class UnipayChannel extends YansongdaChannel
{
    protected function code(): string { return 'unipay'; }
    protected function driver(): string { return 'unipay'; }
    protected function currencies(): array { return ['CNY']; }
    protected function order(PayRecord $record, PayMethod $method, array $extra): array { /* ... */ }
    protected function refundOrder(Refund $refund, PayRecord $record): array { /* ... */ }
    protected function paymentReceipt(array $answer): ChannelReceipt { /* ... */ }
    protected function refundReceipt(Refund $refund, array $answer): ChannelReceipt { /* ... */ }
    protected function notifyReceipt(array $notify): ChannelReceipt { /* ... */ }
    protected function isUnknownOrder(SdkException $exception): bool { /* ... */ }
}
```

A provider yansongda/pay does not carry (Huifu, Stripe, ...): implement `Wsmallnews\Pay\Contracts\RemoteChannel` and register it while the application starts. Money that moves inside the system implements `LocalChannel` instead.

```php
// in a service provider's register()
Pay::extend('huifu', HuifuChannel::class);   // a class name or a closure; a built-in code can be replaced
```

The channel's switch, methods and accounts are read from `sn-pay.channels.huifu` like any built-in one. A channel instance is resolved on every call, so it keeps nothing of a request.

## The wallet channel

The channel itself is built in; it only needs balances. A package that owns balances implements `Wsmallnews\Pay\Contracts\BalanceProvider` and binds it:

```php
$this->app->bind(BalanceProvider::class, MyBalances::class);
```

The methods of the channel are then whatever `methods()` returns (wallet type references). The provider is handed the payable's `Money` and returns a snapshot with the charge; pay stores it on the record and gives it back on refund, so the provider never has to convert twice.

## Panel and cashier

The package registers nothing on a panel by itself. Attach its bundle to the plugin that owns the site; the records follow the data space of their documents.

```php
ShopPlugin::make()->site('main', ...)->bundle(PayBundle::make());
```

It adds two read-only resources, payment records and refunds. The cashier lists the payment methods as tiles and hands the choice to its host:

```blade
<livewire:sn-pay::components.pay-methods :options="\Wsmallnews\Pay\Facades\Pay::options($order, $member)" :contained="false" />
```

```php
use Livewire\Attributes\On;

#[On('sn-pay-method-selected')]
public function payStart(string $channel, string $method): void
{
    // Pay::checkout($this->order, $this->user)->via($channel, $method)->pay();
}
```

The component never starts a payment: the host owns the document and decides what a choice starts. `only` keeps the given tiles, `current` marks the selected one.

Package-specific contracts and pitfalls are summed up in [resources/boost/guidelines/core.blade.php](resources/boost/guidelines/core.blade.php).

## Testing

```bash
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](.github/CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## Credits

- [smallnews](https://github.com/Wsmallnews)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
