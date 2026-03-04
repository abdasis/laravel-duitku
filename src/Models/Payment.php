<?php

namespace Abdasis\Duitku\Models;

use Abdasis\Duitku\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Payment extends Model
{
    protected $fillable = [
        'payable_type',
        'payable_id',
        'merchant_order_id',
        'duitku_order_id',
        'payment_url',
        'amount',
        'admin_fee',
        'payment_method',
        'status',
        'result_code',
        'reference',
        'product_details',
        'metadata',
    ];

    public function getTable(): string
    {
        return config('duitku.table_name', 'payments');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'admin_fee' => 'integer',
            'status' => PaymentStatus::class,
            'metadata' => 'array',
        ];
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isPending(): bool
    {
        return $this->status === PaymentStatus::Pending;
    }

    public function isSuccess(): bool
    {
        return $this->status === PaymentStatus::Success;
    }

    public function isFailed(): bool
    {
        return $this->status === PaymentStatus::Failed;
    }

    public function isExpired(): bool
    {
        return $this->status === PaymentStatus::Expired;
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', PaymentStatus::Pending);
    }

    public function scopeSuccess(Builder $query): void
    {
        $query->where('status', PaymentStatus::Success);
    }

    public function scopeFailed(Builder $query): void
    {
        $query->where('status', PaymentStatus::Failed);
    }
}
