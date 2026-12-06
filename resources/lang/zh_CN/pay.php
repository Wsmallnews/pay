<?php

// translations for Wsmallnews/Pay
return [
    'global_default' => [
        'navigation_group' => '支付',
    ],

    'channel' => [
        'wechat' => '微信支付',
        'alipay' => '支付宝',
        'wallet' => '余额支付',
    ],

    'method' => [
        'mp' => '公众号',
        'mini' => '小程序',
        'app' => 'APP',
        'h5' => 'H5',
        'scan' => '扫码',
        'web' => '电脑网站',
        'wap' => '手机网站',
    ],

    'pay_status' => [
        'pending' => '待支付',
        'paid' => '已支付',
        'closed' => '已关闭',
        'refunded' => '已退款',
    ],

    'refund_status' => [
        'processing' => '退款中',
        'succeeded' => '退款成功',
        'failed' => '退款失败',
    ],

    'close_reason' => [
        'superseded' => '被新的支付替代',
        'expired' => '已过期',
        'prepay_failed' => '渠道下单失败',
        'channel_closed' => '渠道已关闭',
    ],

    'strand_reason' => [
        'payable_paid' => '单据已支付',
        'payable_closed' => '单据已关闭',
        'payable_missing' => '单据不存在',
        'amount_mismatch' => '到账金额与支付单不符',
    ],

    'errors' => [
        'payable_missing' => '未找到待支付的订单。',
        'payable_not_pending' => '订单当前无法支付。',
        'invalid_amount' => '金额无效。',
        'currency_mismatch' => '支付币种必须是 :currency。',
        'exceeds_remaining' => '支付金额超过了待支付金额。',
        'unsupported_method' => '该支付方式不支持这笔支付。',
        'prepay_failed' => '支付渠道暂时无法下单，请稍后重试。',
        'not_refundable' => '可退款金额不足。',
        'wallet_needs_payer' => '登录后才能使用余额支付。',
        'wallet_insufficient' => '余额不足。',
    ],

    'pay_methods' => [
        'empty_heading' => '暂无可用的支付方式',
        'empty_description' => '请稍后再试，或联系客服。',
    ],

    'column' => [
        'pay_sn' => '支付单号',
        'refund_sn' => '退款单号',
        'payer' => '付款人',
        'payable' => '单据',
        'refundable' => '退款单据',
        'title' => '标题',
        'channel' => '支付渠道',
        'pay_method' => '支付方式',
        'account' => '商户账户',
        'currency' => '币种',
        'pay_fee' => '应付金额',
        'real_fee' => '实收金额',
        'refunded_fee' => '已退金额',
        'refund_fee' => '退款金额',
        'real_refund_fee' => '实际退款金额',
        'refund_type' => '退款类型',
        'status' => '状态',
        'remark' => '退款原因',
        'failed_reason' => '失败原因',
        'transaction_id' => '渠道交易号',
        'channel_data' => '渠道数据',
        'channel_response' => '渠道原始数据',
        'paid_at' => '支付时间',
        'expired_at' => '过期时间',
        'created_at' => '创建时间',
    ],

    'infolist' => [
        'attempt' => '支付信息',
        'refund' => '退款信息',
        'refunds' => '退款记录',
        'closed' => '关闭原因',
        'stranded' => '搁浅原因',
        'channel_data' => '渠道数据',
    ],

    'pay_record_resource' => [
        'model_label' => '支付单',
        'plural_model_label' => '支付单',
        'navigation_label' => '支付单',
    ],

    'refund_resource' => [
        'model_label' => '退款单',
        'plural_model_label' => '退款单',
        'navigation_label' => '退款单',
    ],

    'pay_record_table' => [
        'search_placeholder' => '搜索支付单...',
    ],

    'refund_table' => [
        'search_placeholder' => '搜索退款单...',
    ],
];
