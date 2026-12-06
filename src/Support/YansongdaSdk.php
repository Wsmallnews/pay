<?php

namespace Wsmallnews\Pay\Support;

use Closure;
use Illuminate\Support\Collection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Wsmallnews\Pay\Contracts\PayConfigProvider;
use Yansongda\Artful\Contract\ConfigInterface;
use Yansongda\Pay\Pay as YansongdaPay;

/**
 * The one place that talks to yansongda/pay. The SDK keeps its configuration in a static container,
 * so it is started once at boot and an account is written into it only when its credentials changed.
 */
class YansongdaSdk
{
    /** @var array<string, string> "driver.account" => fingerprint of the credentials the SDK holds */
    protected array $loaded = [];

    /** Start the SDK once per process: call at boot, never during a request. */
    public static function boot(): void
    {
        YansongdaPay::config([
            '_force' => true,
            'logger' => (array) config('sn-pay.sdk_logger', []),
            'http' => ['timeout' => 5.0, 'connect_timeout' => 5.0],
        ]);
    }

    /** Make sure the SDK knows the account; $format turns the stored parameters into the SDK's shape. */
    public function account(string $driver, string $account, ?Closure $format = null): void
    {
        $credentials = app(PayConfigProvider::class)->credentials($driver, $account);

        if ($format !== null) {
            $credentials = $format($credentials);
        }

        $key = "{$driver}.{$account}";
        $fingerprint = md5((string) json_encode($credentials));

        if (($this->loaded[$key] ?? null) === $fingerprint) {
            return;
        }

        YansongdaPay::get(ConfigInterface::class)->set($key, $credentials);

        $this->loaded[$key] = $fingerprint;
    }

    /** Run one SDK shortcut (mp, scan, query, close, refund, ...) with the given order. */
    public function call(string $driver, string $shortcut, array $order = []): mixed
    {
        return YansongdaPay::{$driver}()->{$shortcut}($order);
    }

    /**
     * Verify a notification of the account. $request is what the provider's callback() reads:
     * a PSR request, or its parameters. It is always passed in: the SDK would otherwise read
     * php://input, which application servers that keep the process alive do not refill.
     */
    public function callback(string $driver, string $account, ServerRequestInterface | array $request): Collection
    {
        return YansongdaPay::{$driver}()->callback($request, ['_config' => $account]);
    }

    public function acknowledge(string $driver): ResponseInterface
    {
        return YansongdaPay::{$driver}()->success();
    }
}
