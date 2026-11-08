<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Ramsey\Uuid\UuidInterface;

interface BookingStorage
{
    public function getAndLock(): ?Booking;

    public function hasOverlap(string $roomId, BookingSlot $slot): bool;
    public function save(string $roomId, BookingSlot $slot): void;
}
