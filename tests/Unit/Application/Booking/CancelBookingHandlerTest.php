<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Booking;

use App\Application\Booking\CancelBookingHandler;
use App\Application\Booking\Command\CancelBookingCommand;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingRepository;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\NotBookingAuthorException;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use RuntimeException;

final class CancelBookingHandlerTest extends TestCase
{
    private MockObject&BookingRepository $bookings;
    private MockObject&BookingLogger $logger;
    private CancelBookingHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bookings = $this->createMock(BookingRepository::class);
        $this->logger = $this->createMock(BookingLogger::class);

        $this->handler = new CancelBookingHandler(
            bookings: $this->bookings,
            logger: $this->logger,
        );
    }

    #[Test]
    public function cancelsBookingSuccessfully(): void
    {
        $bookingId = Uuid::uuid4();
        $userId = Uuid::uuid4()->toString();
        $roomId = Uuid::uuid4()->toString();

        $command = new CancelBookingCommand(
            bookingId: $bookingId->toString(),
            userId: $userId,
        );

        $booking = Booking::reconstitute(
            id: $bookingId,
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot(),
        );

        $this->bookings
            ->expects($this->once())
            ->method('getById')
            ->with($this->callback(static fn ($id) => $id->toString() === $bookingId->toString()))
            ->willReturn($booking);

        $this->bookings
            ->expects($this->once())
            ->method('deleteExclusively')
            ->with($booking);

        $this->logger
            ->expects($this->once())
            ->method('logCancelled');

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsBookingNotFoundExceptionWhenBookingDoesNotExist(): void
    {
        $command = new CancelBookingCommand(
            bookingId: Uuid::uuid4()->toString(),
            userId: Uuid::uuid4()->toString(),
        );

        $this->bookings
            ->expects($this->once())
            ->method('getById')
            ->willThrowException(new BookingNotFoundException('Not found'));

        $this->bookings->expects($this->never())->method('deleteExclusively');
        $this->logger->expects($this->never())->method('logCancelled');

        $this->expectException(BookingNotFoundException::class);
        $this->handler->handle($command);
    }

    #[Test]
    public function throwsNotBookingAuthorExceptionWhenNonAuthorTriesToCancel(): void
    {
        $bookingId = Uuid::uuid4();
        $authorId = Uuid::uuid4()->toString();
        $imposterId = Uuid::uuid4()->toString();

        $command = new CancelBookingCommand(
            bookingId: $bookingId->toString(),
            userId: $imposterId,
        );

        $booking = Booking::reconstitute(
            id: $bookingId,
            roomId: Uuid::uuid4()->toString(),
            userId: $authorId,
            title: 'test-1',
            slot: $this->createSlot(),
        );

        $this->bookings
            ->expects($this->once())
            ->method('getById')
            ->willReturn($booking);

        $this->bookings->expects($this->never())->method('deleteExclusively');
        $this->logger->expects($this->never())->method('logCancelled');

        $this->expectException(NotBookingAuthorException::class);
        $this->handler->handle($command);
    }

    #[Test]
    public function logsOnlyAfterSuccessfulDelete(): void
    {
        $bookingId = Uuid::uuid4();
        $userId = Uuid::uuid4()->toString();

        $command = new CancelBookingCommand(
            bookingId: $bookingId->toString(),
            userId: $userId,
        );

        $booking = Booking::reconstitute(
            id: $bookingId,
            roomId: Uuid::uuid4()->toString(),
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot(),
        );

        $this->bookings
            ->expects($this->once())
            ->method('getById')
            ->willReturn($booking);

        $this->bookings
            ->expects($this->once())
            ->method('deleteExclusively')
            ->willThrowException(new RuntimeException('DB error'));

        $this->logger->expects($this->never())->method('logCancelled');

        $this->expectException(RuntimeException::class);
        $this->handler->handle($command);
    }

    private function createSlot(): BookingSlot
    {
        return BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone('Europe/Moscow')),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone('Europe/Moscow')),
            officeTimezone: new DateTimeZone('Europe/Moscow'),
        );
    }
}
