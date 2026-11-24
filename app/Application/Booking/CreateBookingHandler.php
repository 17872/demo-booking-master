<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Command\CreateBookingCommand;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingCreationPolicy;
use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingRepository;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\InvalidBookingTimeException;
use App\Domain\Booking\RoomProvider;
use App\Domain\Booking\UserProvider;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Ramsey\Uuid\Uuid;

use function sprintf;

final readonly class CreateBookingHandler
{
    public function __construct(
        private RoomProvider $rooms,
        private UserProvider $users,
        private BookingCreationPolicy $policy,
        private BookingRepository $bookings,
        private BookingLogger $logger,
    ) {
    }

    public function handle(CreateBookingCommand $command): void
    {
        $room = $this->rooms->getById($command->roomId);
        $this->users->getById($command->userId);

        $officeTimezone = new DateTimeZone($room->timezone);

        $slot = BookingSlot::fromClientTimes(
            start: $this->parseIso8601($command->startsAtIso),
            end: $this->parseIso8601($command->endsAtIso),
            officeTimezone: $officeTimezone,
        );

        $this->policy->ensureCanCreate($room, $slot, $officeTimezone);

        $booking = Booking::create(
            id: Uuid::uuid4(),
            roomId: $room->id,
            userId: $command->userId,
            title: $command->title,
            slot: $slot,
        );

        $this->bookings->saveExclusively($booking);

        $this->logger->logCreated(
            bookingId: $booking->getId(),
            roomId: $booking->getRoomId(),
            userId: $booking->getUserId(),
            slot: $booking->getSlot(),
        );
    }

    private function parseIso8601(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (Exception $exception) {
            throw new InvalidBookingTimeException(
                sprintf('Invalid ISO 8601 datetime: %s.', $value),
                previous: $exception,
            );
        }
    }
}
