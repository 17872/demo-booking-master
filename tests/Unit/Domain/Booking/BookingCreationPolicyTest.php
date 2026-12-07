<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\BookingCreationPolicy;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\OfficeIsClosedException;
use App\Domain\Booking\Exceptions\OutsideWorkingHoursException;
use App\Domain\Booking\OfficeSchedule;
use App\Domain\Booking\OfficeWorkingHours;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookingCreationPolicyTest extends TestCase
{
    private const string OFFICE_TZ = 'Europe/Moscow';

    #[Test]
    public function allowsCreationOnWorkingDayWithinHours(): void
    {
        $schedule = $this->createMock(OfficeSchedule::class);
        $schedule->expects($this->once())
            ->method('isWorkingDay')
            ->willReturn(true);

        $policy = new BookingCreationPolicy(
            workingHours: new OfficeWorkingHours(),
            officeSchedule: $schedule,
        );

        $slot = $this->createSlot('10:00', '11:00');

        $policy->ensureCanCreate($slot, new DateTimeZone(self::OFFICE_TZ));

        self::assertSame(60, $slot->durationInMinutes());
    }

    #[Test]
    public function rejectsCreationOnWeekend(): void
    {
        $schedule = $this->createMock(OfficeSchedule::class);
        $schedule->expects($this->once())
            ->method('isWorkingDay')
            ->willReturn(false);

        $policy = new BookingCreationPolicy(
            workingHours: new OfficeWorkingHours(),
            officeSchedule: $schedule,
        );

        $slot = $this->createSlot('10:00', '11:00');

        $this->expectException(OfficeIsClosedException::class);

        $policy->ensureCanCreate($slot, new DateTimeZone(self::OFFICE_TZ));
    }

    #[Test]
    public function rejectsCreationOutsideWorkingHours(): void
    {
        $schedule = $this->createMock(OfficeSchedule::class);
        $schedule->expects($this->never())
            ->method('isWorkingDay');

        $policy = new BookingCreationPolicy(
            workingHours: new OfficeWorkingHours(),
            officeSchedule: $schedule,
        );

        $slot = $this->createSlot('08:00', '09:00');

        $this->expectException(OutsideWorkingHoursException::class);

        $policy->ensureCanCreate($slot, new DateTimeZone(self::OFFICE_TZ));
    }

    private function createSlot(string $startTime, string $endTime): BookingSlot
    {
        $tz = new DateTimeZone(self::OFFICE_TZ);

        return BookingSlot::fromClientTimes(
            start: new DateTimeImmutable("2026-11-09 {$startTime}:00", $tz),
            end: new DateTimeImmutable("2026-11-09 {$endTime}:00", $tz),
            officeTimezone: $tz,
        );
    }
}
