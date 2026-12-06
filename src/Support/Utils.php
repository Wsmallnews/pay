<?php

namespace Wsmallnews\Pay\Support;

use Wsmallnews\Pay\Exceptions\PayException;

/** Pay package configuration and model lookups. */
class Utils
{
    /** @param  string|null  $name  Configuration key (dot notation) */
    public static function getConfig(?string $name = null, mixed $default = null): mixed
    {
        $config = config('sn-pay');

        return $name ? (data_get($config, $name) ?? $default) : $config;
    }

    /**
     * @param  string  $name  Model name (e.g. 'pay_record', 'refund')
     * @param  bool  $shouldException  Whether to throw when the name is not configured
     *
     * @throws PayException
     */
    public static function getModel(string $name, bool $shouldException = true): ?string
    {
        $model = self::getConfig('models')[$name] ?? null;

        if (blank($model) && $shouldException) {
            throw new PayException("Model [{$name}] is not configured in sn-pay.models.");
        }

        return $model;
    }

    public static function getPayRecordModel(): string
    {
        return (string) self::getModel('pay_record');
    }

    public static function getRefundModel(): string
    {
        return (string) self::getModel('refund');
    }

    /** @param  string|null  $type  Directory type */
    public static function getFileDirectory(?string $type = null): string
    {
        return (string) self::getConfig('file_directory', 'sn/pay/') . ($type ? $type . '/' : '') . date('Ymd');
    }
}
