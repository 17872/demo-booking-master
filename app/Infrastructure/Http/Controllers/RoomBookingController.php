<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Booking\GetRoomBookingsForTodayHandler;
use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\RoomBookingsForTodayReadModel;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class RoomBookingController
{
    public function __construct(
        private GetRoomBookingsForTodayHandler $getRoomBookingsForTodayHandler,
    ) {
    }

    /**
     * GET /api/rooms/{room}/bookings/today
     */
    public function today(string $room): JsonResponse
    {
        try {
            $result = $this->getRoomBookingsForTodayHandler->handle(roomId: $room);
        } catch (RoomNotFoundException $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return new JsonResponse([
            'data' => array_map(
                static fn (RoomBookingsForTodayReadModel $booking): array => [
                    'id' => $booking->id->toString(),
                    'room_id' => $booking->roomId,
                    'author_id' => $booking->authorId,
                    'starts_at' => $booking->startsAtUtc->format('c'),
                    'ends_at' => $booking->endsAtUtc->format('c'),
                    'duration_minutes' => $booking->durationMinutes,
                ],
                $result['data'],
            ),
            'meta' => [
                'date' => $result['date'],
                'timezone' => $result['timezone'],
                'total' => $result['total'],
            ],
        ]);
    }
}
