<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotelDocument extends Model
{
    protected $table = 'hotel_documents';

    protected $fillable = ['reservation_id', 'created_by', 'type', 'number', 'issued_on'];

    protected function casts(): array
    {
        return ['issued_on' => 'date'];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
