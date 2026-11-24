<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Booking;

use App\Application\Booking\Command\CreateBookingCommand;
use App\Application\Booking\CreateBookingHandler;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingCreationPolicy;
use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingRepository;
use App\Domain\Booking\Exceptions\OfficeIsClosedException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\Exceptions\UserNotFoundException;
use App\Domain\Booking\RoomProvider;
use App\Domain\Booking\RoomReadModel;
use App\Domain\Booking\UserProvider;
use App\Domain\Booking\UserReadModel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CreateBookingHandlerTest extends TestCase
{
    private MockObject&RoomProvider $rooms;
    private MockObject&UserProvider $users;
    private MockObject&BookingCreationPolicy $policy;
    private MockObject&BookingRepository $bookings;
    private MockObject&BookingLogger $logger;
    private CreateBookingHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rooms = $this->createMock(RoomProvider::class);
        $this->users = $this->createMock(UserProvider::class);
        $this->policy = $this->createMock(BookingCreationPolicy::class);
        $this->bookings = $this->createMock(BookingRepository::class);
        $this->logger = $this->createMock(BookingLogger::class);

        $this->handler = new CreateBookingHandler(
            rooms: $this->rooms,
            users: $this->users,
            policy: $this->policy,
            bookings: $this->bookings,
            logger: $this->logger,
        );
    }

    #[Test]
    public function createsBookingSuccessfully(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            userId: 'user-1',
            title: 'title-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->expects($this->once())
            ->method('getById')
            ->with('room-1')
            ->willReturn(new RoomReadModel(
                id: 'room-1',
                officeId: 'office-1',
                timezone: 'Europe/Moscow',
            ));

        $this->users
            ->expects($this->once())
            ->method('getById')
            ->with('user-1')
            ->willReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->expects($this->once())
            ->method('ensureCanCreate')
            ->willReturn(null);

        $this->bookings
            ->expects($this->once())
            ->method('saveExclusively')
            ->with($this->isInstanceOf(Booking::class))
            ->willReturn(null);

        $this->logger
            ->expects($this->once())
            ->method('logCreated')
            ->willReturn(null);

        $this->handler->handle($command);

        self::assertTrue(true);
    }

    #[Test]
    public function throwsRoomNotFoundExceptionWhenRoomDoesNotExist(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'non-existent',
            userId: 'user-1',
            title: 'title-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->expects($this->once())
            ->method('getById')
            ->willThrowException(new RoomNotFoundException('Room not found'));

        $this->users->expects($this->never())->method('getById');
        $this->policy->expects($this->never())->method('ensureCanCreate');
        $this->bookings->expects($this->never())->method('saveExclusively');
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(RoomNotFoundException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsUserNotFoundExceptionWhenUserDoesNotExist(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            userId: 'non-existent',
            title: 'title-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->expects($this->once())
            ->method('getById')
            ->willReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->expects($this->once())
            ->method('getById')
            ->willThrowException(new UserNotFoundException('User not found'));

        $this->policy->expects($this->never())->method('ensureCanCreate');
        $this->bookings->expects($this->never())->method('saveExclusively');
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(UserNotFoundException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsOfficeIsClosedExceptionOnWeekend(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            userId: 'user-1',
            title: 'title-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->expects($this->once())
            ->method('getById')
            ->willReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->expects($this->once())
            ->method('getById')
            ->willReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->expects($this->once())
            ->method('ensureCanCreate')
            ->willThrowException(new OfficeIsClosedException('Office is closed'));

        $this->bookings->expects($this->never())->method('saveExclusively');
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(OfficeIsClosedException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsRoomAlreadyBookedExceptionOnOverlap(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            userId: 'user-1',
            title: 'title-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->expects($this->once())
            ->method('getById')
            ->willReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->expects($this->once())
            ->method('getById')
            ->willReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->expects($this->once())
            ->method('ensureCanCreate')
            ->willReturn(null);

        $this->bookings
            ->expects($this->once())
            ->method('saveExclusively')
            ->willThrowException(new RoomAlreadyBookedException('Room is busy'));

        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(RoomAlreadyBookedException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function logsOnlyAfterSuccessfulSave(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            userId: 'user-1',
            title: 'title-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->expects($this->once())
            ->method('getById')
            ->willReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->expects($this->once())
            ->method('getById')
            ->willReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->expects($this->once())
            ->method('ensureCanCreate')
            ->willReturn(null);

        $this->bookings
            ->expects($this->once())
            ->method('saveExclusively')
            ->willThrowException(new RoomAlreadyBookedException('Room is busy'));

        $this->logger->expects($this->never())->method('logCreated');

        try {
            $this->handler->handle($command);
        } catch (RoomAlreadyBookedException) {
            // ожидаемо
        }
    }
}
