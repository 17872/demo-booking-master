<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Booking\BookingQueryRepository;
use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\RoomBookingsForTodayReadModel;
use App\Domain\Booking\RoomProvider;
use DateTimeImmutable;
use DateTimeZone;

use function sprintf;

final readonly class GetRoomBookingsForTodayHandler
{
    public function __construct(
        private RoomProvider $rooms,
        private BookingQueryRepository $queryRepository,
    ) {
    }

    /**
     * @return array{
     *     data: list<RoomBookingsForTodayReadModel>,
     *     date: string,
     *     timezone: string,
     *     total: int
     * }
     *
     * @throws RoomNotFoundException
     */
    public function handle(string $roomId, ?DateTimeImmutable $now = null): array
    {
        $room = $this->rooms->getById($roomId);
        $officeTz = new DateTimeZone($room->timezone);

        // "Сегодня" определяется по локальному времени комнаты
        $currentLocal = $now ?? new DateTimeImmutable();
        $currentLocal = $currentLocal->setTimezone($officeTz);

        $localDate = $currentLocal->format('Y-m-d');

        // Начало и конец "сегодня" в локальном времени комнаты
        $localStart = new DateTimeImmutable("{$localDate} 00:00:00", $officeTz);
        $localEnd = new DateTimeImmutable("{$localDate} 23:59:59", $officeTz);

        $bookings = $this->queryRepository->getByRoomAndLocalDate(
            roomId: $room->id,
            localDateStart: $localStart,
            localDateEnd: $localEnd,
        );

        return [
            'data' => $bookings,
            'date' => $localDate,
            'timezone' => $room->timezone,
            'total' => count($bookings),
        ];
    }
}
