<?php

declare(strict_types=1);

namespace App\Domain\Booking\Services;

use App\Domain\Booking\Exceptions\OfficeIsClosedException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Domain\Booking\Ports\BookingRepository;
use App\Domain\Room\OfficeCalendar;
use App\Domain\Room\Room;
use DateTimeImmutable;
use DateTimeZone;

final class BookingService
{
    public function __construct(
        private readonly OfficeCalendar $calendar,
        private readonly BookingRepository $bookings
    ) {
    }

    public function book(Room $room, DateTimeImmutable $clientStart, DateTimeImmutable $clientEnd): void
    {
        // 1. ОДИН РАЗ конвертируем время клиента в локальное время офиса
        $officeTz = new DateTimeZone($room->timezone);
        $localStart = $clientStart->setTimezone($officeTz);
        $localEnd = $clientEnd->setTimezone($officeTz);

        // 2. Создаем VO (здесь сработают проверки шага и длительности)
        $slot = new BookingSlot($localStart, $localEnd);

        // 3. Спрашиваем агрегат Room, подходит ли ему этот слот
        $room->ensureCanAccommodate($slot);

        // 4. Проверяем праздники (внешний порт)
        $localDate = $localStart->format('Y-m-d');
        if (!$this->calendar->isWorkingDay($localDate, $room->id)) {
            throw new OfficeIsClosedException('Офис не работает в этот день (выходной или праздник).');
        }

        // 5. Проверяем пересечения
        if ($this->bookings->hasOverlap($room->id, $slot)) {
            throw new RoomAlreadyBookedException('Комната уже забронирована на это время.');
        }

        // 6. Сохраняем
        $this->bookings->save($room->id, $slot);
    }
}
