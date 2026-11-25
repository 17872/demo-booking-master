<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\OutsideWorkingHoursException;
use App\Domain\Booking\OfficeWorkingHours;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OfficeWorkingHoursTest extends TestCase
{
    private OfficeWorkingHours $policy;
    private DateTimeZone $officeTz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new OfficeWorkingHours();
        $this->officeTz = new DateTimeZone('Europe/Moscow');
    }

    #[Test]
    public function acceptsSlotWithinWorkingHours(): void
    {
        $slot = $this->createSlot('09:00', '10:00');
        $this->policy->ensureSlotFits($slot, $this->officeTz);
        self::assertSame(60, $slot->durationInMinutes());
    }

    #[Test]
    public function acceptsSlotEndingExactlyAt20(): void
    {
        $slot = $this->createSlot('19:00', '20:00');
        $this->policy->ensureSlotFits($slot, $this->officeTz);
        self::assertSame(60, $slot->durationInMinutes());
    }

    #[Test]
    public function rejectsSlotStartingBefore9(): void
    {
        $this->expectException(OutsideWorkingHoursException::class);

        $slot = $this->createSlot('08:45', '09:45');
        $this->policy->ensureSlotFits($slot, $this->officeTz);
    }

    #[Test]
    public function rejectsSlotEndingAfter20(): void
    {
        $this->expectException(OutsideWorkingHoursException::class);

        $slot = $this->createSlot('19:00', '20:15');
        $this->policy->ensureSlotFits($slot, $this->officeTz);
    }

    #[Test]
    public function rejectsSlotCrossingLocalMidnight(): void
    {
        $this->expectException(OutsideWorkingHoursException::class);

        // 23:00 → 00:00 следующего дня в локальном времени офиса
        $slot = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 23:00:00', $this->officeTz),
            end: new DateTimeImmutable('2026-11-10 00:00:00', $this->officeTz),
            officeTimezone: $this->officeTz,
        );

        $this->policy->ensureSlotFits($slot, $this->officeTz);
    }

    private function createSlot(string $startTime, string $endTime): BookingSlot
    {
        return BookingSlot::fromClientTimes(
            start: new DateTimeImmutable("2026-11-09 {$startTime}:00", $this->officeTz),
            end: new DateTimeImmutable("2026-11-09 {$endTime}:00", $this->officeTz),
            officeTimezone: $this->officeTz,
        );
    }
}
