<?php

declare(strict_types=1);

namespace App\Infrastructure\Room\Persistence\Eloquent;

use App\Infrastructure\Booking\Persistence\Eloquent\Booking;
use App\Infrastructure\Office\Persistence\Eloquent\Office;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['office_id', 'name', 'capacity'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;
    use HasUuids;

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    protected static function newFactory()
    {
        return RoomFactory::new();
    }
}
