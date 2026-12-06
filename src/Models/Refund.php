<?php

namespace Wsmallnews\Pay\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Wsmallnews\Pay\Enums;
use Wsmallnews\Pay\Support\Utils;
use Wsmallnews\Support\Casts\MoneyCast;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;

/** One refund of one payment record, through the same channel the money came from. */
class Refund extends SupportModel
{
    protected $table = 'sn_pay_refunds';

    protected $casts = [
        'channel_response' => 'array',
        'channel_data' => 'array',
        'refund_fee' => MoneyCast::class . ':currency',
        'real_refund_fee' => MoneyCast::class . ':currency',
        'status' => Enums\RefundStatus::class,
    ];

    /** Refunds the channel has not decided yet; their amount stays reserved. */
    public function scopeProcessing(Builder $query): Builder
    {
        return $query->where('status', Enums\RefundStatus::Processing);
    }

    public function scopeForPayable(Builder $query, string $morphType, int | string $id): Builder
    {
        return $query->where('refundable_type', $morphType)->where('refundable_id', $id);
    }

    public function payRecord(): BelongsTo
    {
        return $this->belongsTo(Utils::getPayRecordModel(), 'pay_record_id');
    }

    public function refundable(): MorphTo
    {
        return $this->morphTo();
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }
}
