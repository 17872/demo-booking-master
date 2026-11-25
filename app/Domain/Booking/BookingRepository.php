<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use Ramsey\Uuid\UuidInterface;

interface BookingRepository
{
    /**
     * @throws RoomAlreadyBookedException
     */
    public function saveExclusively(Booking $booking): void;

    /**
     * @throws BookingNotFoundException
     */
    public function getById(UuidInterface $id): Booking;

    /**
     * @throws BookingNotFoundException
     */
    public function deleteExclusively(Booking $booking): void;
}
