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
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class CancelBookingHandlerTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private BookingRepository $bookings;
    private BookingLogger $logger;
    private CancelBookingHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bookings = Mockery::mock(BookingRepository::class);
        $this->logger = Mockery::mock(BookingLogger::class);

        $this->handler = new CancelBookingHandler(
            bookings: $this->bookings,
            logger: $this->logger,
        );
    }

    #[Test]
    public function cancelsBookingSuccessfully(): void
    {
        $bookingId = Uuid::uuid4();
        $command = new CancelBookingCommand(
            bookingId: $bookingId->toString(),
            userId: 'user-1',
        );

        $booking = Booking::create(
            id: $bookingId,
            roomId: 'room-1',
            authorId: 'user-1',
            slot: $this->createSlot(),
        );

        $this->bookings
            ->shouldReceive('getById')
            ->with(Mockery::on(static fn (Uuid $id): bool => $id->toString() === $bookingId->toString()))
            ->once()
            ->andReturn($booking);

        $this->bookings
            ->shouldReceive('deleteExclusively')
            ->with($booking)
            ->once()
            ->andReturnNull();

        $this->logger
            ->shouldReceive('logCancelled')
            ->once()
            ->andReturnNull();

        $this->handler->handle($command);

        self::assertTrue(true);
    }

    #[Test]
    public function throwsBookingNotFoundExceptionWhenBookingDoesNotExist(): void
    {
        $command = new CancelBookingCommand(
            bookingId: Uuid::uuid4()->toString(),
            userId: 'user-1',
        );

        $this->bookings
            ->shouldReceive('getById')
            ->andThrow(new BookingNotFoundException('Not found'));

        $this->bookings->shouldNotReceive('deleteExclusively');
        $this->logger->shouldNotReceive('logCancelled');

        $this->expectException(BookingNotFoundException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsNotBookingAuthorExceptionWhenNonAuthorTriesToCancel(): void
    {
        $bookingId = Uuid::uuid4();
        $command = new CancelBookingCommand(
            bookingId: $bookingId->toString(),
            userId: 'user-2', // не автор
        );

        $booking = Booking::create(
            id: $bookingId,
            roomId: 'room-1',
            authorId: 'user-1', // автор
            slot: $this->createSlot(),
        );

        $this->bookings
            ->shouldReceive('getById')
            ->andReturn($booking);

        $this->bookings->shouldNotReceive('deleteExclusively');
        $this->logger->shouldNotReceive('logCancelled');

        $this->expectException(NotBookingAuthorException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function logsOnlyAfterSuccessfulDelete(): void
    {
        $bookingId = Uuid::uuid4();
        $command = new CancelBookingCommand(
            bookingId: $bookingId->toString(),
            userId: 'user-1',
        );

        $booking = Booking::create(
            id: $bookingId,
            roomId: 'room-1',
            authorId: 'user-1',
            slot: $this->createSlot(),
        );

        $this->bookings
            ->shouldReceive('getById')
            ->andReturn($booking);

        $this->bookings
            ->shouldReceive('deleteExclusively')
            ->andThrow(new \RuntimeException('DB error'));

        $this->logger->shouldNotReceive('logCancelled');

        $this->expectException(\RuntimeException::class);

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