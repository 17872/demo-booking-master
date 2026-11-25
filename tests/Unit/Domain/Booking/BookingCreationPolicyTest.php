<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\BookingCreationPolicy;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\OfficeIsClosedException;
use App\Domain\Booking\Exceptions\OutsideWorkingHoursException;
use App\Domain\Booking\OfficeSchedule;
use App\Domain\Booking\OfficeWorkingHours;
use App\Domain\Booking\RoomReadModel;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class BookingCreationPolicyTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const string OFFICE_TZ = 'Europe/Moscow';

    #[Test]
    public function allowsCreationOnWorkingDayWithinHours(): void
    {
        $schedule = Mockery::mock(OfficeSchedule::class);
        $schedule->shouldReceive('isWorkingDay')->once()->andReturn(true);

        $policy = new BookingCreationPolicy(
            workingHours: new OfficeWorkingHours(),
            officeSchedule: $schedule,
        );

        $room = new RoomReadModel(
            id: Uuid::uuid4()->toString(),
            officeId: Uuid::uuid4()->toString(),
            timezone: self::OFFICE_TZ,
        );
        $slot = $this->createSlot('10:00', '11:00');

        $policy->ensureCanCreate($room, $slot, new DateTimeZone(self::OFFICE_TZ));
    }

    #[Test]
    public function rejectsCreationOnWeekend(): void
    {
        $schedule = Mockery::mock(OfficeSchedule::class);
        $schedule->shouldReceive('isWorkingDay')->once()->andReturn(false);

        $policy = new BookingCreationPolicy(
            workingHours: new OfficeWorkingHours(),
            officeSchedule: $schedule,
        );

        $room = new RoomReadModel(
            id: Uuid::uuid4()->toString(),
            officeId: Uuid::uuid4()->toString(),
            timezone: self::OFFICE_TZ,
        );
        $slot = $this->createSlot('10:00', '11:00');

        $this->expectException(OfficeIsClosedException::class);
        $policy->ensureCanCreate($room, $slot, new DateTimeZone(self::OFFICE_TZ));
    }

    #[Test]
    public function rejectsCreationOutsideWorkingHours(): void
    {
        $schedule = Mockery::mock(OfficeSchedule::class);
        $schedule->shouldNotReceive('isWorkingDay');

        $policy = new BookingCreationPolicy(
            workingHours: new OfficeWorkingHours(),
            officeSchedule: $schedule,
        );

        $room = new RoomReadModel(
            id: Uuid::uuid4()->toString(),
            officeId: Uuid::uuid4()->toString(),
            timezone: self::OFFICE_TZ,
        );
        $slot = $this->createSlot('08:00', '09:00');

        $this->expectException(OutsideWorkingHoursException::class);
        $policy->ensureCanCreate($room, $slot, new DateTimeZone(self::OFFICE_TZ));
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
