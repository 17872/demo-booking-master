<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\NotBookingAuthorException;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class BookingTest extends TestCase
{
    #[Test]
    public function authorCanCancelOwnBooking(): void
    {
        $userId = Uuid::uuid4()->toString();
        $booking = $this->createBooking(userId: $userId);

        $booking->ensureCanBeCancelledBy($userId);

        self::assertSame($userId, $booking->getUserId());
    }

    #[Test]
    public function nonAuthorCannotCancelBooking(): void
    {
        $booking = $this->createBooking(userId: Uuid::uuid4()->toString());

        $this->expectException(NotBookingAuthorException::class);
        $booking->ensureCanBeCancelledBy(Uuid::uuid4()->toString());
    }

    #[Test]
    public function createsBookingWithAllFields(): void
    {
        $id = Uuid::uuid4();
        $roomId = Uuid::uuid4()->toString();
        $userId = Uuid::uuid4()->toString();
        $slot = $this->createSlot();

        $booking = Booking::reconstitute(
            id: $id,
            roomId: $roomId,
            userId: $userId,
            title: 'test-1',
            slot: $slot,
        );

        self::assertSame($id->toString(), $booking->getId()->toString());
        self::assertSame($roomId, $booking->getRoomId());
        self::assertSame($userId, $booking->getUserId());
        self::assertSame($slot, $booking->getSlot());
    }

    private function createBooking(string $userId): Booking
    {
        return Booking::reconstitute(
            id: Uuid::uuid4(),
            roomId: Uuid::uuid4()->toString(),
            userId: $userId,
            title: 'test-1',
            slot: $this->createSlot(),
        );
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
