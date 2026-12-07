<?php

declare(strict_types=1);

namespace App\Infrastructure\Office\Persistence\Eloquent;

use App\Infrastructure\Room\Persistence\Eloquent\Room;
use Database\Factories\OfficeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'timezone'])]
class Office extends Model
{
    /** @use HasFactory<OfficeFactory> */
    use HasFactory;
    use HasUuids;

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return OfficeFactory
     */
    protected static function newFactory()
    {
        return OfficeFactory::new();
    }
}
