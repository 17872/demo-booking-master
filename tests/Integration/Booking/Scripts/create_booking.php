<?php

declare(strict_types=1);

require __DIR__ . '/../../../../vendor/autoload.php';

$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSlot;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Infrastructure\Booking\Persistence\EloquentBookingRepository;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

use function sprintf;

$userId = $argv[1] ?? 'user-1';
$startTime = $argv[2] ?? '10:00';
$endTime = $argv[3] ?? '11:00';

try {
    $tz = new DateTimeZone('Europe/Moscow');
    $slot = BookingSlot::fromClientTimes(
        start: new DateTimeImmutable(sprintf('2026-11-09 %s:00', $startTime), $tz),
        end: new DateTimeImmutable(sprintf('2026-11-09 %s:00', $endTime), $tz),
        officeTimezone: $tz,
    );

    $booking = Booking::create(
        id: Uuid::uuid4(),
        roomId: 'room-1',
        userId: $userId,
        title: 'test-1',
        slot: $slot,
    );

    $repo = new EloquentBookingRepository(DB::connection());
    $repo->saveExclusively($booking);

    echo "OK\n";
} catch (RoomAlreadyBookedException) {
    echo "CONFLICT\n";
} catch (\Throwable $e) {
    echo sprintf("ERROR: %s\n", $e->getMessage());
}
