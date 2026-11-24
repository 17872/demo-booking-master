<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\NotBookingAuthorException;
use Ramsey\Uuid\UuidInterface;

final class Booking
{
    private function __construct(
        public readonly UuidInterface $id,
        public readonly string $roomId,
        public readonly string $authorId,
        public readonly BookingSlot $slot,
    ) {
    }

    public static function create(
        UuidInterface $id,
        string $roomId,
        string $authorId,
        BookingSlot $slot,
    ): self {
        return new self(
            id: $id,
            roomId: $roomId,
            authorId: $authorId,
            slot: $slot,
        );
    }

    public static function restore(
        UuidInterface $id,
        string $roomId,
        string $authorId,
        BookingSlot $slot,
    ): self {
        return new self(
            id: $id,
            roomId: $roomId,
            authorId: $authorId,
            slot: $slot,
        );
    }

    public function ensureCanBeCancelledBy(string $userId): void
    {
        if ($this->authorId !== $userId) {
            throw new NotBookingAuthorException('Only the author can cancel this booking.');
        }
    }
}
