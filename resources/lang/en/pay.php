<?php

// translations for Wsmallnews/Pay
return [
    'global_default' => [
        'navigation_group' => 'Payments',
    ],

    'channel' => [
        'wechat' => 'WeChat Pay',
        'alipay' => 'Alipay',
        'wallet' => 'Balance',
    ],

    'method' => [
        'mp' => 'Official Account',
        'mini' => 'Mini Program',
        'app' => 'App',
        'h5' => 'H5',
        'scan' => 'Scan QR',
        'web' => 'Desktop web',
        'wap' => 'Mobile web',
    ],

    'pay_status' => [
        'pending' => 'Pending',
        'paid' => 'Paid',
        'closed' => 'Closed',
        'refunded' => 'Refunded',
    ],

    'refund_status' => [
        'processing' => 'Refunding',
        'succeeded' => 'Refunded',
        'failed' => 'Refund failed',
    ],

    'close_reason' => [
        'superseded' => 'Replaced by a newer attempt',
        'expired' => 'Expired',
        'prepay_failed' => 'Channel order failed',
        'channel_closed' => 'Closed by the channel',
    ],

    'strand_reason' => [
        'payable_paid' => 'Document already paid',
        'payable_closed' => 'Document closed',
        'payable_missing' => 'Document missing',
        'amount_mismatch' => 'Amount differs from the attempt',
    ],

    'errors' => [
        'payable_missing' => 'The order to pay was not found.',
        'payable_not_pending' => 'This order cannot be paid right now.',
        'invalid_amount' => 'The amount is not valid.',
        'currency_mismatch' => 'The payment must be in :currency.',
        'exceeds_remaining' => 'The amount exceeds what is left to pay.',
        'unsupported_method' => 'This payment method cannot be used here.',
        'prepay_failed' => 'The payment channel is unavailable, please try again later.',
        'not_refundable' => 'Not enough can be refunded.',
        'wallet_needs_payer' => 'Sign in to pay with a balance.',
        'wallet_insufficient' => 'Insufficient balance.',
    ],

    'pay_methods' => [
        'empty_heading' => 'No payment method available',
        'empty_description' => 'Please try again later or contact support.',
    ],

    'column' => [
        'pay_sn' => 'Payment No.',
        'refund_sn' => 'Refund No.',
        'payer' => 'Payer',
        'payable' => 'Document',
        'refundable' => 'Document',
        'title' => 'Title',
        'channel' => 'Channel',
        'pay_method' => 'Method',
        'account' => 'Merchant account',
        'currency' => 'Currency',
        'pay_fee' => 'Amount',
        'real_fee' => 'Collected',
        'refunded_fee' => 'Refunded',
        'refund_fee' => 'Refund amount',
        'real_refund_fee' => 'Refunded',
        'refund_type' => 'Refund type',
        'status' => 'Status',
        'remark' => 'Reason',
        'failed_reason' => 'Failure reason',
        'transaction_id' => 'Channel transaction',
        'channel_data' => 'Channel data',
        'channel_response' => 'Channel response',
        'paid_at' => 'Paid at',
        'expired_at' => 'Expires at',
        'created_at' => 'Created at',
    ],

    'infolist' => [
        'attempt' => 'Payment',
        'refund' => 'Refund',
        'refunds' => 'Refunds',
        'closed' => 'Closed because',
        'stranded' => 'Stranded because',
        'channel_data' => 'Channel data',
    ],

    'pay_record_resource' => [
        'model_label' => 'Payment',
        'plural_model_label' => 'Payments',
        'navigation_label' => 'Payments',
    ],

    'refund_resource' => [
        'model_label' => 'Refund',
        'plural_model_label' => 'Refunds',
        'navigation_label' => 'Refunds',
    ],

    'pay_record_table' => [
        'search_placeholder' => 'Search payments...',
    ],

    'refund_table' => [
        'search_placeholder' => 'Search refunds...',
    ],
];
