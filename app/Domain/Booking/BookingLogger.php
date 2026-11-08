<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Ramsey\Uuid\UuidInterface;

interface BookingLogger
{
    public function logCreated(
        UuidInterface $bookingId,
        string $roomId,
        string $authorId,
        BookingSlot $slot,
    ): void;

    public function logCancelled(
        UuidInterface $bookingId,
        string $roomId,
        string $authorId,
    ): void;
}
