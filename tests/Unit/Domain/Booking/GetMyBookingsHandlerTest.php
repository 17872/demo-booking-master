<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Booking;

use App\Application\Booking\GetMyBookingsHandler;
use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class GetMyBookingsHandlerTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private BookingQueryRepository $queryRepository;
    private GetMyBookingsHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->queryRepository = Mockery::mock(BookingQueryRepository::class);
        $this->handler = new GetMyBookingsHandler(
            queryRepository: $this->queryRepository,
        );
    }

    #[Test]
    public function returnsBookingsWithPagination(): void
    {
        $bookings = [
            new BookingReadModel(
                id: Uuid::uuid4(),
                roomId: 'room-1',
                startsAtUtc: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone('UTC')),
                endsAtUtc: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone('UTC')),
                durationMinutes: 60,
            ),
        ];

        $this->queryRepository
            ->shouldReceive('getByAuthor')
            ->with('user-1', 20, 0)
            ->once()
            ->andReturn($bookings);

        $this->queryRepository
            ->shouldReceive('countByAuthor')
            ->with('user-1')
            ->once()
            ->andReturn(1);

        $result = $this->handler->handle(authorId: 'user-1', page: 1, perPage: 20);

        self::assertSame($bookings, $result['data']);
        self::assertSame(1, $result['total']);
        self::assertSame(1, $result['page']);
        self::assertSame(20, $result['per_page']);
    }

    #[Test]
    public function limitsPerPageToMaximum(): void
    {
        $this->queryRepository
            ->shouldReceive('getByAuthor')
            ->with('user-1', 100, 0) // должно быть ограничено до 100
            ->once()
            ->andReturn([]);

        $this->queryRepository
            ->shouldReceive('countByAuthor')
            ->with('user-1')
            ->once()
            ->andReturn(0);

        $result = $this->handler->handle(authorId: 'user-1', page: 1, perPage: 500);

        self::assertSame(100, $result['per_page']);
    }

    #[Test]
    public function calculatesOffsetCorrectlyForPage2(): void
    {
        $this->queryRepository
            ->shouldReceive('getByAuthor')
            ->with('user-1', 20, 20) // page=2, perPage=20 → offset=20
            ->once()
            ->andReturn([]);

        $this->queryRepository
            ->shouldReceive('countByAuthor')
            ->with('user-1')
            ->once()
            ->andReturn(25);

        $result = $this->handler->handle(authorId: 'user-1', page: 2, perPage: 20);

        self::assertSame(2, $result['page']);
        self::assertSame(25, $result['total']);
    }

    #[Test]
    public function returnsEmptyListWhenNoBookings(): void
    {
        $this->queryRepository
            ->shouldReceive('getByAuthor')
            ->andReturn([]);

        $this->queryRepository
            ->shouldReceive('countByAuthor')
            ->andReturn(0);

        $result = $this->handler->handle(authorId: 'user-1');

        self::assertSame([], $result['data']);
        self::assertSame(0, $result['total']);
    }
}