<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\RoomNotFoundException;

interface RoomProvider
{
    /**
     * @throws RoomNotFoundException
     */
    public function getById(string $roomId): RoomReadModel;
}
