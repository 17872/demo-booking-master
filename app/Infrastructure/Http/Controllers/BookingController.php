<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Booking\CancelBookingHandler;
use App\Application\Booking\Command\CancelBookingCommand;
use App\Application\Booking\Command\CreateBookingCommand;
use App\Application\Booking\CreateBookingHandler;
use App\Application\Booking\GetMyBookingsHandler;
use App\Domain\Booking\BookingReadModel;
use App\Domain\Booking\Exceptions\BookingNotFoundException;
use App\Domain\Booking\Exceptions\InvalidBookingDurationException;
use App\Domain\Booking\Exceptions\InvalidBookingStepException;
use App\Domain\Booking\Exceptions\InvalidBookingTimeException;
use App\Domain\Booking\Exceptions\NotBookingAuthorException;
use App\Domain\Booking\Exceptions\OfficeIsClosedException;
use App\Domain\Booking\Exceptions\OutsideWorkingHoursException;
use App\Domain\Booking\Exceptions\RoomAlreadyBookedException;
use App\Domain\Booking\Exceptions\RoomNotFoundException;
use App\Domain\Booking\Exceptions\UserNotFoundException;
use App\Infrastructure\Http\Requests\CancelBookingRequest;
use App\Infrastructure\Http\Requests\CreateBookingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final readonly class BookingController
{
    public function __construct(
        private CreateBookingHandler $createHandler,
        private CancelBookingHandler $cancelHandler,
        private GetMyBookingsHandler $getMyBookingsHandler,
    ) {
    }

    /**
     * GET /api/bookings
     */
    public function index(Request $request): JsonResponse
    {
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 20);

        $result = $this->getMyBookingsHandler->handle(
            userId: $this->userId($request),
            page: $page,
            perPage: $perPage,
        );

        return new JsonResponse([
            'data' => array_map(
                static fn (BookingReadModel $booking): array => [
                    'id' => $booking->id->toString(),
                    'room_id' => $booking->roomId,
                    'starts_at' => $booking->startsAtUtc->format('c'),
                    'ends_at' => $booking->endsAtUtc->format('c'),
                    'duration_minutes' => $booking->durationMinutes,
                ],
                $result['data'],
            ),
            'meta' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
            ],
        ]);
    }

    /**
     * POST /api/bookings
     */
    public function store(CreateBookingRequest $request): JsonResponse
    {
        try {
            $this->createHandler->handle(new CreateBookingCommand(
                roomId: (string) $request->validated('room_id'),
                userId: $this->userId($request),
                title: (string) $request->validated('title'),
                startsAtIso: (string) $request->validated('starts_at'),
                endsAtIso: (string) $request->validated('ends_at'),
            ));
        } catch (RoomNotFoundException | UserNotFoundException $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        } catch (
            InvalidBookingTimeException
            | InvalidBookingStepException
            | InvalidBookingDurationException
            | OutsideWorkingHoursException
            | OfficeIsClosedException $exception
        ) {
            throw new UnprocessableEntityHttpException($exception->getMessage(), $exception);
        } catch (RoomAlreadyBookedException $exception) {
            throw new ConflictHttpException($exception->getMessage(), $exception);
        }

        return new JsonResponse(
            data: ['status' => 'created'],
            status: Response::HTTP_CREATED,
        );
    }

    /**
     * DELETE /api/bookings/{booking_id}
     */
    public function destroy(CancelBookingRequest $request): JsonResponse
    {
        try {
            $this->cancelHandler->handle(new CancelBookingCommand(
                bookingId: (string) $request->validated('booking_id'),
                userId: $this->userId($request),
            ));
        } catch (BookingNotFoundException $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        } catch (NotBookingAuthorException $exception) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }

        return new JsonResponse(
            data: null,
            status: Response::HTTP_NO_CONTENT,
        );
    }

    private function userId(Request $request): string
    {
        $user = $request->user();

        if ($user === null) {
            throw new UnauthorizedHttpException('Bearer');
        }

        $id = $user->getAuthIdentifier();

        if ($id === null) {
            throw new UnauthorizedHttpException('Bearer');
        }

        return (string) $id;
    }
}
