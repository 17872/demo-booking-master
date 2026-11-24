<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Booking\BookingLogger;
use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\BookingRepository;
use App\Domain\Booking\OfficeSchedule;
use App\Domain\Booking\RoomProvider;
use App\Domain\Booking\UserProvider;
use App\Infrastructure\Booking\Adapters\DatabaseOfficeSchedule;
use App\Infrastructure\Booking\Adapters\DatabaseRoomProvider;
use App\Infrastructure\Booking\Adapters\DatabaseUserProvider;
use App\Infrastructure\Booking\Logging\FileBookingLogger;
use App\Infrastructure\Booking\Persistence\Eloquent\EloquentBookingQueryRepository;
use App\Infrastructure\Booking\Persistence\Eloquent\EloquentBookingRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

final class BookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BookingRepository::class, EloquentBookingRepository::class);
        $this->app->bind(BookingQueryRepository::class, EloquentBookingQueryRepository::class);
        $this->app->bind(RoomProvider::class, DatabaseRoomProvider::class);
        $this->app->bind(UserProvider::class, DatabaseUserProvider::class);
        $this->app->bind(OfficeSchedule::class, DatabaseOfficeSchedule::class);

        $this->app->bind(
            BookingLogger::class,
            static fn (): BookingLogger => new FileBookingLogger(
                logger: Log::channel('bookings'),
            ),
        );
    }
}
