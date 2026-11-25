<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Booking;

use App\Application\Booking\GetMyBookingsHandler;
use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingReadModel;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class GetMyBookingsHandlerTest extends TestCase
{
    private MockObject&BookingQueryRepository $queryRepository;
    private GetMyBookingsHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->queryRepository = $this->createMock(BookingQueryRepository::class);

        $this->handler = new GetMyBookingsHandler(
            queryRepository: $this->queryRepository,
        );
    }

    #[Test]
    public function returnsBookingsWithPagination(): void
    {
        $userId = Uuid::uuid4()->toString();

        $bookings = [
            new BookingReadModel(
                id: Uuid::uuid4(),
                roomId: Uuid::uuid4()->toString(),
                startsAtUtc: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone('UTC')),
                endsAtUtc: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone('UTC')),
                durationMinutes: 60,
            ),
        ];

        $this->queryRepository
            ->expects($this->once())
            ->method('getByAuthor')
            ->with($userId, 20, 0)
            ->willReturn($bookings);

        $this->queryRepository
            ->expects($this->once())
            ->method('countByAuthor')
            ->with($userId)
            ->willReturn(1);

        $result = $this->handler->handle(userId: $userId, page: 1, perPage: 20);

        self::assertSame($bookings, $result['data']);
        self::assertSame(1, $result['total']);
        self::assertSame(1, $result['page']);
        self::assertSame(20, $result['per_page']);
    }

    #[Test]
    public function limitsPerPageToMaximum(): void
    {
        $userId = Uuid::uuid4()->toString();

        $this->queryRepository
            ->expects($this->once())
            ->method('getByAuthor')
            ->with($userId, 100, 0)
            ->willReturn([]);

        $this->queryRepository
            ->expects($this->once())
            ->method('countByAuthor')
            ->with($userId)
            ->willReturn(0);

        $result = $this->handler->handle(userId: $userId, page: 1, perPage: 500);

        self::assertSame(100, $result['per_page']);
    }

    #[Test]
    public function calculatesOffsetCorrectlyForPage2(): void
    {
        $userId = Uuid::uuid4()->toString();

        $this->queryRepository
            ->expects($this->once())
            ->method('getByAuthor')
            ->with($userId, 20, 20)
            ->willReturn([]);

        $this->queryRepository
            ->expects($this->once())
            ->method('countByAuthor')
            ->with($userId)
            ->willReturn(25);

        $result = $this->handler->handle(userId: $userId, page: 2, perPage: 20);

        self::assertSame(2, $result['page']);
        self::assertSame(25, $result['total']);
    }

    #[Test]
    public function returnsEmptyListWhenNoBookings(): void
    {
        $userId = Uuid::uuid4()->toString();

        $this->queryRepository
            ->expects($this->once())
            ->method('getByAuthor')
            ->willReturn([]);

        $this->queryRepository
            ->expects($this->once())
            ->method('countByAuthor')
            ->willReturn(0);

        $result = $this->handler->handle(userId: $userId);

        self::assertSame([], $result['data']);
        self::assertSame(0, $result['total']);
    }
}
