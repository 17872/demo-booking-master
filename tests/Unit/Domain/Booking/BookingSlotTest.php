<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\InvalidBookingDurationException;
use App\Domain\Booking\Exceptions\InvalidBookingStepException;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookingSlotTest extends TestCase
{
    private const string OFFICE_TZ = 'Europe/Moscow';

    #[Test]
    public function createsValidSlotSuccessfully(): void
    {
        $slot = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        self::assertSame(60, $slot->durationInMinutes());
    }

    #[Test]
    public function rejectsEndBeforeStart(): void
    {
        $this->expectException(InvalidBookingDurationException::class);

        BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );
    }

    #[Test]
    public function rejectsEndEqualToStart(): void
    {
        $this->expectException(InvalidBookingDurationException::class);

        BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );
    }

    #[Test]
    public function rejectsDurationLessThan15Minutes(): void
    {
        $this->expectException(InvalidBookingDurationException::class);

        BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 10:10:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );
    }

    #[Test]
    public function rejectsDurationMoreThan4Hours(): void
    {
        $this->expectException(InvalidBookingDurationException::class);

        BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 15:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );
    }

    #[Test]
    public function rejectsDurationNotMultipleOf15(): void
    {
        $this->expectException(InvalidBookingStepException::class);

        BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 10:20:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );
    }

    #[Test]
    public function rejectsStartTimeNotAlignedTo15Minutes(): void
    {
        $this->expectException(InvalidBookingStepException::class);

        BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:07:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );
    }

    #[Test]
    public function rejectsTimeWithSeconds(): void
    {
        $this->expectException(InvalidBookingStepException::class);

        BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:30', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );
    }

    #[Test]
    public function overlapsWithOverlappingSlot(): void
    {
        $slot1 = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        $slot2 = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:30:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 11:30:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        self::assertTrue($slot1->overlapsWith($slot2));
        self::assertTrue($slot2->overlapsWith($slot1));
    }

    #[Test]
    public function doesNotOverlapWhenAdjacent(): void
    {
        $slot1 = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        $slot2 = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 12:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        self::assertFalse($slot1->overlapsWith($slot2));
        self::assertFalse($slot2->overlapsWith($slot1));
    }

    #[Test]
    public function doesNotOverlapWhenDisjoint(): void
    {
        $slot1 = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        $slot2 = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 14:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable('2026-11-09 15:00:00', new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        self::assertFalse($slot1->overlapsWith($slot2));
    }

    #[Test]
    public function convertsClientTimeToUtc(): void
    {
        $slot = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone('Europe/Moscow')),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone('Europe/Moscow')),
            officeTimezone: new DateTimeZone('Europe/Moscow'),
        );

        // Москва = UTC+3, значит 10:00 MSK = 07:00 UTC
        self::assertSame('07:00', $slot->startUtc()->format('H:i'));
        self::assertSame('08:00', $slot->endUtc()->format('H:i'));
    }

    #[Test]
    #[DataProvider('validDurationsProvider')]
    public function acceptsAllValidDurations(int $minutes): void
    {
        $slot = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone(self::OFFICE_TZ)),
            end: new DateTimeImmutable("2026-11-09 10:{$minutes}:00", new DateTimeZone(self::OFFICE_TZ)),
            officeTimezone: new DateTimeZone(self::OFFICE_TZ),
        );

        self::assertSame($minutes, $slot->durationInMinutes());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function validDurationsProvider(): iterable
    {
        yield 'minimum 15 min' => [15];
        yield '30 min' => [30];
        yield '45 min' => [45];
        yield '1 hour' => [60];
        yield '2 hours' => [120];
        yield '3 hours' => [180];
        yield 'maximum 240 min' => [240];
    }
}
