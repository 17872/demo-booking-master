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
use App\Domain\Booking\OfficeSchedule;
use App\Domain\Booking\OfficeWorkingHours;
use App\Domain\Booking\RoomProvider;
use App\Domain\Booking\RoomReadModel;
use App\Domain\Booking\UserProvider;
use App\Domain\Booking\UserReadModel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class CreateBookingHandlerTest extends TestCase
{
    private MockObject&RoomProvider $rooms;
    private MockObject&UserProvider $users;
    private OfficeWorkingHours $workingHours;
    private MockObject&OfficeSchedule $officeSchedule;
    private BookingCreationPolicy $policy;
    private MockObject&BookingRepository $bookings;
    private MockObject&BookingLogger $logger;
    private CreateBookingHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rooms = $this->createMock(RoomProvider::class);
        $this->users = $this->createMock(UserProvider::class);
        $this->workingHours = new OfficeWorkingHours();

        $this->workingHours = new OfficeWorkingHours();
        $this->officeSchedule = $this->createMock(OfficeSchedule::class);

        $this->policy = new BookingCreationPolicy(
            workingHours: $this->workingHours,
            officeSchedule: $this->officeSchedule,
        );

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
        $roomId = Uuid::uuid4()->toString();
        $userId = Uuid::uuid4()->toString();
        $command = $this->createValidCommand($roomId, $userId);

        $this->rooms->expects($this->once())->method('getById')->with($roomId)->willReturn($this->createValidRoom($roomId));
        $this->users->expects($this->once())->method('getById')->with($userId)->willReturn($this->createValidUser($userId));
        $this->officeSchedule->expects($this->once())->method('isWorkingDay')->willReturn(true);

        $this->bookings->expects($this->once())->method('saveExclusively')->with($this->isInstanceOf(Booking::class));
        $this->logger->expects($this->once())->method('logCreated');

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsRoomNotFoundExceptionWhenRoomDoesNotExist(): void
    {
        $command = $this->createValidCommand();

        $this->rooms->expects($this->once())->method('getById')->willThrowException(new RoomNotFoundException('Room not found'));

        $this->users->expects($this->never())->method('getById');
        $this->officeSchedule->expects($this->never())->method('isWorkingDay');
        $this->bookings->expects($this->never())->method('saveExclusively');
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(RoomNotFoundException::class);
        $this->handler->handle($command);
    }

    #[Test]
    public function throwsUserNotFoundExceptionWhenUserDoesNotExist(): void
    {
        $roomId = Uuid::uuid4()->toString();
        $command = $this->createValidCommand(roomId: $roomId);

        $this->rooms->expects($this->once())->method('getById')->willReturn($this->createValidRoom($roomId));
        $this->users->expects($this->once())->method('getById')->willThrowException(new UserNotFoundException('User not found'));
        $this->officeSchedule->expects($this->never())->method('isWorkingDay');

        $this->bookings->expects($this->never())->method('saveExclusively');
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(UserNotFoundException::class);
        $this->handler->handle($command);
    }

    #[Test]
    public function throwsOfficeIsClosedExceptionOnWeekend(): void
    {
        $roomId = Uuid::uuid4()->toString();
        $userId = Uuid::uuid4()->toString();
        $command = $this->createValidCommand($roomId, $userId);

        $this->rooms->expects($this->once())->method('getById')->willReturn($this->createValidRoom($roomId));
        $this->users->expects($this->once())->method('getById')->willReturn($this->createValidUser($userId));
        $this->officeSchedule->expects($this->once())->method('isWorkingDay')->willReturn(false);

        $this->bookings->expects($this->never())->method('saveExclusively');
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(OfficeIsClosedException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsRoomAlreadyBookedExceptionOnOverlap(): void
    {
        $roomId = Uuid::uuid4()->toString();
        $userId = Uuid::uuid4()->toString();
        $command = $this->createValidCommand($roomId, $userId);

        $this->rooms->expects($this->once())->method('getById')->willReturn($this->createValidRoom($roomId));
        $this->users->expects($this->once())->method('getById')->willReturn($this->createValidUser($userId));
        $this->officeSchedule->expects($this->once())->method('isWorkingDay')->willReturn(true);

        $this->bookings->expects($this->once())->method('saveExclusively')->willThrowException(new RoomAlreadyBookedException('Room is busy'));
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(RoomAlreadyBookedException::class);
        $this->handler->handle($command);
    }

    #[Test]
    public function doesNotLogWhenSaveFails(): void
    {
        $roomId = Uuid::uuid4()->toString();
        $userId = Uuid::uuid4()->toString();
        $command = $this->createValidCommand($roomId, $userId);

        $this->rooms->expects($this->once())->method('getById')->willReturn($this->createValidRoom($roomId));
        $this->users->expects($this->once())->method('getById')->willReturn($this->createValidUser($userId));
        $this->officeSchedule->expects($this->once())->method('isWorkingDay')->willReturn(true);

        $this->bookings->expects($this->once())->method('saveExclusively')->willThrowException(new RoomAlreadyBookedException('Room is busy'));
        $this->logger->expects($this->never())->method('logCreated');

        $this->expectException(RoomAlreadyBookedException::class);
        $this->handler->handle($command);
    }

    private function createValidCommand(?string $roomId = null, ?string $userId = null): CreateBookingCommand
    {
        return new CreateBookingCommand(
            roomId: $roomId ?? Uuid::uuid4()->toString(),
            userId: $userId ?? Uuid::uuid4()->toString(),
            title: 'Планерка команды',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );
    }

    private function createValidRoom(string $roomId): RoomReadModel
    {
        return new RoomReadModel(
            id: $roomId,
            officeId: Uuid::uuid4()->toString(),
            timezone: 'Europe/Moscow',
        );
    }

    private function createValidUser(string $userId): UserReadModel
    {
        return new UserReadModel(id: $userId);
    }
}
