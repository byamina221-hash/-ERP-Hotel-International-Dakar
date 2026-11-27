<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservation extends Model
{
    protected $fillable = [
        'reference', 'client_id', 'room_id', 'created_by', 'channel',
        'arrival_date', 'departure_date', 'status', 'nightly_rate',
        'early_checkin_fee', 'total_amount', 'currency', 'checked_in_at',
        'checked_out_at', 'notes', 'light_housekeeping_consent',
    ];

    protected function casts(): array
    {
        return [
            'arrival_date' => 'date',
            'departure_date' => 'date',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'nightly_rate' => 'decimal:2',
            'early_checkin_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'light_housekeeping_consent' => 'boolean',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function onlinePaymentLinks(): HasMany
    {
        return $this->hasMany(OnlinePaymentLink::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(HotelDocument::class);
    }

    public function housekeepingTasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class);
    }
}
