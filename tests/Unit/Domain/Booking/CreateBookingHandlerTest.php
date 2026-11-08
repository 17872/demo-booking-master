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
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CreateBookingHandlerTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private RoomProvider $rooms;
    private UserProvider $users;
    private BookingCreationPolicy $policy;
    private BookingRepository $bookings;
    private BookingLogger $logger;
    private CreateBookingHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rooms = Mockery::mock(RoomProvider::class);
        $this->users = Mockery::mock(UserProvider::class);
        $this->policy = Mockery::mock(BookingCreationPolicy::class);
        $this->bookings = Mockery::mock(BookingRepository::class);
        $this->logger = Mockery::mock(BookingLogger::class);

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
            authorId: 'user-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->shouldReceive('getById')
            ->with('room-1')
            ->once()
            ->andReturn(new RoomReadModel(
                id: 'room-1',
                officeId: 'office-1',
                timezone: 'Europe/Moscow',
            ));

        $this->users
            ->shouldReceive('getById')
            ->with('user-1')
            ->once()
            ->andReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->shouldReceive('ensureCanCreate')
            ->once()
            ->andReturnNull();

        $this->bookings
            ->shouldReceive('saveExclusively')
            ->with(Mockery::type(Booking::class))
            ->once()
            ->andReturnNull();

        $this->logger
            ->shouldReceive('logCreated')
            ->once()
            ->andReturnNull();

        $this->handler->handle($command);

        // Если дошли до сюда — тест пройден
        self::assertTrue(true);
    }

    #[Test]
    public function throwsRoomNotFoundExceptionWhenRoomDoesNotExist(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'non-existent',
            authorId: 'user-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->shouldReceive('getById')
            ->andThrow(new RoomNotFoundException('Room not found'));

        $this->users->shouldNotReceive('getById');
        $this->bookings->shouldNotReceive('saveExclusively');
        $this->logger->shouldNotReceive('logCreated');

        $this->expectException(RoomNotFoundException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsUserNotFoundExceptionWhenUserDoesNotExist(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            authorId: 'non-existent',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->shouldReceive('getById')
            ->andReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->shouldReceive('getById')
            ->andThrow(new UserNotFoundException('User not found'));

        $this->bookings->shouldNotReceive('saveExclusively');

        $this->expectException(UserNotFoundException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsOfficeIsClosedExceptionOnWeekend(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            authorId: 'user-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->shouldReceive('getById')
            ->andReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->shouldReceive('getById')
            ->andReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->shouldReceive('ensureCanCreate')
            ->andThrow(new OfficeIsClosedException('Office is closed'));

        $this->bookings->shouldNotReceive('saveExclusively');

        $this->expectException(OfficeIsClosedException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function throwsRoomAlreadyBookedExceptionOnOverlap(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            authorId: 'user-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->shouldReceive('getById')
            ->andReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->shouldReceive('getById')
            ->andReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->shouldReceive('ensureCanCreate')
            ->andReturnNull();

        $this->bookings
            ->shouldReceive('saveExclusively')
            ->andThrow(new RoomAlreadyBookedException('Room is busy'));

        $this->logger->shouldNotReceive('logCreated');

        $this->expectException(RoomAlreadyBookedException::class);

        $this->handler->handle($command);
    }

    #[Test]
    public function logsOnlyAfterSuccessfulSave(): void
    {
        $command = new CreateBookingCommand(
            roomId: 'room-1',
            authorId: 'user-1',
            startsAtIso: '2026-11-09T10:00:00+03:00',
            endsAtIso: '2026-11-09T11:00:00+03:00',
        );

        $this->rooms
            ->shouldReceive('getById')
            ->andReturn(new RoomReadModel(id: 'room-1', officeId: 'office-1', timezone: 'Europe/Moscow'));

        $this->users
            ->shouldReceive('getById')
            ->andReturn(new UserReadModel(id: 'user-1'));

        $this->policy
            ->shouldReceive('ensureCanCreate')
            ->andReturnNull();

        // Сохранение падает
        $this->bookings
            ->shouldReceive('saveExclusively')
            ->andThrow(new RoomAlreadyBookedException('Room is busy'));

        // Лог не должен вызываться
        $this->logger->shouldNotReceive('logCreated');

        try {
            $this->handler->handle($command);
        } catch (RoomAlreadyBookedException) {
            // ожидаемо
        }
    }
}