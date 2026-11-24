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
        $booking = $this->createBooking(userId: 'user-1');

        $booking->ensureCanBeCancelledBy('user-1');

        // Если исключение не брошено — тест пройден
        self::assertTrue(true);
    }

    #[Test]
    public function nonAuthorCannotCancelBooking(): void
    {
        $booking = $this->createBooking(userId: 'user-1');

        $this->expectException(NotBookingAuthorException::class);

        $booking->ensureCanBeCancelledBy('user-2');
    }

    #[Test]
    public function createsBookingWithAllFields(): void
    {
        $id = Uuid::uuid4();
        $slot = $this->createSlot();

        $booking = Booking::create(
            id: $id,
            roomId: 'room-1',
            userId: 'user-1',
            title: 'test-1',
            slot: $slot,
        );

        self::assertSame($id->toString(), $booking->getId()->toString());
        self::assertSame('room-1', $booking->getRoomId());
        self::assertSame('user-1', $booking->getUserId());
        self::assertSame($slot, $booking->getSlot());
    }

    private function createBooking(string $userId): Booking
    {
        return Booking::create(
            id: Uuid::uuid4(),
            roomId: 'room-1',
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
