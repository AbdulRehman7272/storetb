<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUSES = [
        'new' => 'New', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered',
        'settled' => 'Settled', 'returned' => 'Returned', 'deleted' => 'Deleted', 'cancelled' => 'Cancelled',
    ];

    public const LEGACY_STATUSES = ['confirmed' => 'new', 'packed' => 'new', 'shipped' => 'dispatched', 'exchanged' => 'returned'];

    public function displayStatus(): string
    {
        return self::LEGACY_STATUSES[$this->status] ?? $this->status;
    }
    protected $guarded = [];

    protected function casts(): array
    {
        return ['delivered_at' => 'datetime'];
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function paymentAccount()
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function proofs()
    {
        return $this->hasMany(PaymentProof::class);
    }

    public function histories()
    {
        return $this->hasMany(OrderStatusHistory::class);
    }
}
