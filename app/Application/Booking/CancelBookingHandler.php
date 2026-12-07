<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Command\CancelBookingCommand;
use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingRepository;
use Ramsey\Uuid\Uuid;

final readonly class CancelBookingHandler
{
    public function __construct(
        private BookingRepository $bookings,
        private BookingLogger $logger,
    ) {
    }

    public function handle(CancelBookingCommand $command): void
    {
        $booking = $this->bookings->getById(
            Uuid::fromString($command->bookingId),
        );

        $booking->ensureCanBeCancelledBy($command->userId);

        $this->bookings->deleteExclusively($booking);

        $this->logger->logCancelled(
            bookingId: $booking->getId(),
            roomId: $booking->getRoomId(),
            userId: $booking->getUserId(),
        );
    }
}
