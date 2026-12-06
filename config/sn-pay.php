<?php

use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;

// config for Wsmallnews/Pay
return [
    /**
     * Custom models
     */
    'models' => [
        'pay_record' => PayRecord::class,
        'refund' => Refund::class,
    ],

    /**
     * 支付渠道。
     *
     * 每个渠道：enabled 开关 + methods 可用支付方式（终端）白名单（空 = 渠道支持的全部）；
     * 远程渠道另有 accounts 商户账户，键是账户引用（支付单上的 account 列），值是 yansongda/pay 的账户参数。
     * 证书约定：.pem/.crt 结尾的相对路径解析到 storage/app/private/ 下，也可配绝对路径或证书内容。
     * yansongda/pay 没有的渠道（汇付天下、Stripe 等）经 Pay::extend('huifu', HuifuChannel::class) 注册，
     * 它的开关与账户同样写在这里（channels.huifu），凭据结构由渠道自己解释。
     *
     * 配置源可整体替换：实现 PayConfigProvider 后容器绑定（如按租户存库的配置管理）。
     */
    'channels' => [

        'wechat' => [
            'enabled' => env('SN_PAY_WECHAT_ENABLED', false),
            'methods' => ['mp', 'mini', 'h5', 'app', 'scan'],
            'accounts' => [
                'default' => [
                    // 0 普通商户 2 服务商
                    'mode' => (int) env('SN_PAY_WECHAT_MODE', 0),
                    'app_id' => env('SN_PAY_WECHAT_APP_ID', ''),
                    'mch_id' => env('SN_PAY_WECHAT_MCH_ID', ''),
                    'mch_secret_key' => env('SN_PAY_WECHAT_MCH_SECRET_KEY', ''),
                    'mch_secret_cert' => env('SN_PAY_WECHAT_MCH_SECRET_CERT', ''),
                    'mch_public_cert_path' => env('SN_PAY_WECHAT_MCH_PUBLIC_CERT_PATH', ''),
                    // 服务商模式可选：子商户 / 子应用
                    // 'sub_app_id' => '',
                    // 'sub_mch_id' => '',
                ],
            ],
        ],

        'alipay' => [
            'enabled' => env('SN_PAY_ALIPAY_ENABLED', false),
            'methods' => ['web', 'wap', 'app', 'scan'],
            'accounts' => [
                'default' => [
                    // 0 普通模式 1 服务商模式
                    'mode' => (int) env('SN_PAY_ALIPAY_MODE', 0),
                    'app_id' => env('SN_PAY_ALIPAY_APP_ID', ''),
                    'app_secret_cert' => env('SN_PAY_ALIPAY_APP_SECRET_CERT', ''),
                    'app_public_cert_path' => env('SN_PAY_ALIPAY_APP_PUBLIC_CERT_PATH', ''),
                    'alipay_public_cert_path' => env('SN_PAY_ALIPAY_PUBLIC_CERT_PATH', ''),
                    'alipay_root_cert_path' => env('SN_PAY_ALIPAY_ROOT_CERT_PATH', ''),
                ],
            ],
        ],

        // 钱包余额支付：钱包扩展把 BalanceProvider 绑定到容器后才能用；methods 为空 = 钱包全部可支付的类型
        'wallet' => [
            'enabled' => true,
            'methods' => [],
        ],

    ],

    /** 收款默认使用的商户账户引用（PayConfigProvider::accountFor() 的默认值）。 */
    'default_account' => 'default',

    /** 一次支付尝试等待渠道结果的时间（分钟）；单据自己的过期时间更早时以单据为准。 */
    'pending_minutes' => 120,

    /**
     * 搁浅款：钱已到账但单据已不能收款（已支付、已关闭、单据不存在），是否自动原路退回。
     * 金额与支付单不符的搁浅款一律不自动退，需人工处理。
     */
    'stranded' => [
        'auto_refund' => true,
    ],

    /**
     * 对账：定时向渠道核对仍未结束的支付单 / 退款单（sn-pay:sync）。
     * delay：创建后不足这么多分钟的记录不打扰，留给渠道回调。
     */
    'sync' => [
        'schedule' => true,
        'frequency' => 'everyMinute',
        'delay' => 5,
    ],

    /**
     * 统一回调路由前缀（POST {prefix}/notify/{channel}/{account}）。
     * 特殊部署（如 nginx 路径重写）可覆盖。
     */
    'route_prefix' => 'pay',

    /**
     * 日志通道（支付流水日志）
     */
    'logger' => env('SN_PAY_LOGGER_CHANNEL', env('LOG_CHANNEL', 'stack')),

    /**
     * yansongda/pay 自带的日志；默认关闭，流水日志走上面的 logger。
     */
    'sdk_logger' => [
        'enable' => false,
    ],

    /**
     * 文件基础目录，会自动拼接当前年月日 (仅用于 filament 默认上传组件 (Forms\Components\FileUpload))
     */
    'file_directory' => 'sn/pay/',
];
