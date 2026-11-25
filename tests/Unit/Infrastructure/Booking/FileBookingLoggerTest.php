<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Booking;

use App\Domain\Booking\BookingSlot;
use App\Infrastructure\Booking\Logging\FileBookingLogger;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;

final class FileBookingLoggerTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    #[Test]
    public function logsCreatedBookingWithAllFields(): void
    {
        $psrLogger = Mockery::mock(LoggerInterface::class);
        $bookingId = Uuid::uuid4();
        $roomId = Uuid::uuid4()->toString();
        $userId = Uuid::uuid4()->toString();

        $psrLogger
            ->shouldReceive('info')
            ->once()
            ->withArgs(function (string $message, array $context) use ($bookingId, $roomId, $userId): bool {
                return $message === 'Booking created'
                    && $context['booking_id'] === $bookingId->toString()
                    && $context['room_id'] === $roomId
                    && $context['user_id'] === $userId
                    && $context['duration_minutes'] === 60
                    && isset($context['starts_at_utc'])
                    && isset($context['ends_at_utc']);
            });

        $logger = new FileBookingLogger($psrLogger);

        $slot = BookingSlot::fromClientTimes(
            start: new DateTimeImmutable('2026-11-09 10:00:00', new DateTimeZone('Europe/Moscow')),
            end: new DateTimeImmutable('2026-11-09 11:00:00', new DateTimeZone('Europe/Moscow')),
            officeTimezone: new DateTimeZone('Europe/Moscow'),
        );

        $logger->logCreated($bookingId, $roomId, $userId, $slot);
    }

    #[Test]
    public function logsCancelledBookingWithAllFields(): void
    {
        $psrLogger = Mockery::mock(LoggerInterface::class);
        $bookingId = Uuid::uuid4();
        $roomId = Uuid::uuid4()->toString();
        $userId = Uuid::uuid4()->toString();

        $psrLogger
            ->shouldReceive('info')
            ->once()
            ->withArgs(function (string $message, array $context) use ($bookingId, $roomId, $userId): bool {
                return $message === 'Booking cancelled'
                    && $context['booking_id'] === $bookingId->toString()
                    && $context['room_id'] === $roomId
                    && $context['user_id'] === $userId;
            });

        $logger = new FileBookingLogger($psrLogger);
        $logger->logCancelled($bookingId, $roomId, $userId);
    }
}
