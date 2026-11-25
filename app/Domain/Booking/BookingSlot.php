<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Booking\Exceptions\InvalidBookingDurationException;
use App\Domain\Booking\Exceptions\InvalidBookingStepException;
use DateTimeImmutable;
use DateTimeZone;

use function intdiv;
use function sprintf;

final readonly class BookingSlot
{
    private const int MIN_MINUTES = 15;
    private const int MAX_MINUTES = 240;
    private const int STEP_MINUTES = 15;

    private DateTimeImmutable $startUtc;
    private DateTimeImmutable $endUtc;

    private function __construct(
        DateTimeImmutable $startUtc,
        DateTimeImmutable $endUtc,
    ) {
        $this->startUtc = $startUtc->setTimezone(new DateTimeZone('UTC'));
        $this->endUtc = $endUtc->setTimezone(new DateTimeZone('UTC'));

        $this->guardPositiveDuration();
        $this->guardDurationRange();
        $this->guardDurationStep();
    }

    public static function fromClientTimes(
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        DateTimeZone $officeTimezone,
    ): self {
        $startLocal = $start->setTimezone($officeTimezone);
        $endLocal = $end->setTimezone($officeTimezone);

        self::guardStartAlignment($startLocal);
        self::guardNoSeconds($endLocal);

        return new self(
            startUtc: $start->setTimezone(new DateTimeZone('UTC')),
            endUtc: $end->setTimezone(new DateTimeZone('UTC')),
        );
    }

    public static function fromUtc(
        DateTimeImmutable $startUtc,
        DateTimeImmutable $endUtc,
    ): self {
        self::guardStartAlignment($startUtc);
        self::guardNoSeconds($endUtc);

        return new self($startUtc, $endUtc);
    }

    public function startUtc(): DateTimeImmutable
    {
        return $this->startUtc;
    }

    public function endUtc(): DateTimeImmutable
    {
        return $this->endUtc;
    }

    public function localStart(DateTimeZone $timezone): DateTimeImmutable
    {
        return $this->startUtc->setTimezone($timezone);
    }

    public function localEnd(DateTimeZone $timezone): DateTimeImmutable
    {
        return $this->endUtc->setTimezone($timezone);
    }

    public function durationInMinutes(): int
    {
        return intdiv(
            $this->endUtc->getTimestamp() - $this->startUtc->getTimestamp(),
            60,
        );
    }

    public function overlapsWith(self $other): bool
    {
        return $this->startUtc->getTimestamp() < $other->endUtc->getTimestamp()
            && $this->endUtc->getTimestamp() > $other->startUtc->getTimestamp();
    }

    private function guardPositiveDuration(): void
    {
        if ($this->endUtc <= $this->startUtc) {
            throw new InvalidBookingDurationException('Booking end must be greater than start.');
        }
    }

    private function guardDurationRange(): void
    {
        $minutes = $this->durationInMinutes();

        if ($minutes < self::MIN_MINUTES || $minutes > self::MAX_MINUTES) {
            throw new InvalidBookingDurationException(
                sprintf(
                    'Booking duration must be between %d and %d minutes.',
                    self::MIN_MINUTES,
                    self::MAX_MINUTES,
                ),
            );
        }
    }

    private function guardDurationStep(): void
    {
        if ($this->durationInMinutes() % self::STEP_MINUTES !== 0) {
            throw new InvalidBookingStepException('Booking duration must be a multiple of 15 minutes.');
        }
    }

    private static function guardStartAlignment(DateTimeImmutable $time): void
    {
        $minutes = (int) $time->format('i');
        $seconds = (int) $time->format('s');
        $microseconds = (int) $time->format('u');

        if ($seconds !== 0 || $microseconds !== 0) {
            throw new InvalidBookingStepException('Booking time must not contain seconds or microseconds.');
        }

        if ($minutes % self::STEP_MINUTES !== 0) {
            throw new InvalidBookingStepException('Booking start time must be aligned to 15-minute boundaries.');
        }
    }

    private static function guardNoSeconds(DateTimeImmutable $time): void
    {
        $seconds = (int) $time->format('s');
        $microseconds = (int) $time->format('u');

        if ($seconds !== 0 || $microseconds !== 0) {
            throw new InvalidBookingStepException('Booking time must not contain seconds or microseconds.');
        }
    }
}
