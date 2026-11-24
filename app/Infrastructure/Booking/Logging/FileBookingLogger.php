<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Logging;

use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingSlot;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\UuidInterface;

final readonly class FileBookingLogger implements BookingLogger
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    public function logCreated(
        UuidInterface $bookingId,
        string $roomId,
        string $authorId,
        BookingSlot $slot,
    ): void {
        $this->logger->info('Booking created', [
            'booking_id' => $bookingId->toString(),
            'room_id' => $roomId,
            'author_id' => $authorId,
            'starts_at_utc' => $slot->startUtc()->format('c'),
            'ends_at_utc' => $slot->endUtc()->format('c'),
            'duration_minutes' => $slot->durationInMinutes(),
        ]);
    }

    public function logCancelled(
        UuidInterface $bookingId,
        string $roomId,
        string $authorId,
    ): void {
        $this->logger->info('Booking cancelled', [
            'booking_id' => $bookingId->toString(),
            'room_id' => $roomId,
            'author_id' => $authorId,
        ]);
    }
}
