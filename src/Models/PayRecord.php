<?php

namespace Wsmallnews\Pay\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Money\Money;
use Wsmallnews\Pay\Enums;
use Wsmallnews\Pay\Services\Ledger;
use Wsmallnews\Pay\Support\Utils;
use Wsmallnews\Support\Casts\MoneyCast;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;

/** One payment attempt: what was asked, what arrived, and what was returned. */
class PayRecord extends SupportModel
{
    protected $table = 'sn_pay_records';

    protected $casts = [
        'channel_response' => 'array',
        'channel_data' => 'array',
        'pay_fee' => MoneyCast::class . ':currency',
        'real_fee' => MoneyCast::class . ':currency',
        'refunded_fee' => MoneyCast::class . ':currency',
        'status' => Enums\PayStatus::class,
        'paid_at' => 'datetime',
        'expired_at' => 'datetime',
        'closed_at' => 'datetime',
        'stranded_at' => 'datetime',
    ];

    /** Money arrived that the payable could not take. */
    public function isStranded(): bool
    {
        return $this->stranded_at !== null;
    }

    /** What can still be returned: collected, minus refunded, minus refunds in flight. */
    public function refundable(): Money
    {
        return app(Ledger::class)->recordRefundable($this);
    }

    /** Attempts still waiting for the channel. */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', Enums\PayStatus::Pending);
    }

    /** Attempts whose money was applied to the payable; stranded ones are left out. */
    public function scopeAccepted(Builder $query): Builder
    {
        return $query
            ->whereIn('status', [Enums\PayStatus::Paid, Enums\PayStatus::Refunded])
            ->whereNull('stranded_at');
    }

    public function scopeForPayable(Builder $query, string $morphType, int | string $id): Builder
    {
        return $query->where('payable_type', $morphType)->where('payable_id', $id);
    }

    public function payer(): MorphTo
    {
        return $this->morphTo();
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Utils::getRefundModel(), 'pay_record_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }
}
