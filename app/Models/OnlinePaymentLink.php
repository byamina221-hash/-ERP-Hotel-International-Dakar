<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlinePaymentLink extends Model
{
    protected $fillable = [
        'reservation_id',
        'created_by',
        'payment_id',
        'provider',
        'order_id',
        'provider_session_id',
        'provider_transaction_id',
        'amount_xof',
        'currency',
        'status',
        'checkout_url',
        'expires_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_xof' => 'decimal:2',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
