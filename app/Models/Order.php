<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Order extends Model
{
    protected $fillable = [
        'order_id',
        'amount',
        'tax',
        'job_cd',
        'status',
        'access_id',
        'access_pass',
        'tran_id',
        'paid_at',
        'api_log',
    ];

    protected $hidden = [
        'access_pass',
    ];

    protected $casts = [
        'amount' => 'integer',
        'tax' => 'integer',
        'access_pass' => 'encrypted',
        'paid_at' => 'datetime',
        'api_log' => 'array',
    ];

    public function getRouteKeyName(): string
    {
        return 'order_id';
    }

    public function totalAmount(): int
    {
        return (int) $this->amount + (int) $this->tax;
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['captured', 'void', 'returned', 'failed'], true);
    }
}
