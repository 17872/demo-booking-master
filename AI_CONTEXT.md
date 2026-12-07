# AI Context

Контекст проекта для ИИ-агентов. Читай этот файл перед любыми изменениями.

## О проекте

Сервис бронирования переговорных комнат. Два офиса:
- **Москва** (`Europe/Moscow`, UTC+3) — комнаты: Арбат, Тверская, Остоженка
- **Новосибирск** (`Asia/Novosibirsk`, UTC+7) — комнаты: Обь, Академгородок

Стек: **PHP 8.4 / Laravel 13 / PostgreSQL**. Все ID — UUID v4.

## Архитектура (Group by Layer)

```
app/
├── Domain/Booking/              # Доменное ядро. БЕЗ зависимостей от Laravel.
│   ├── Booking.php              # Агрегат (final readonly)
│   ├── BookingSlot.php          # Value Object с инвариантами
│   ├── BookingCreationPolicy.php# Доменная политика
│   ├── OfficeWorkingHours.php   # Value Object (09:00–20:00)
│   ├── OfficeSchedule.php       # Порт: проверка рабочих дней
│   ├── BookingRepository.php    # Интерфейс (запись)
│   ├── BookingQueryRepository.php# Интерфейс (чтение, CQRS)
│   ├── RoomProvider.php / UserProvider.php / BookingLogger.php
│   └── Exceptions/              # Типизированные доменные исключения
│
├── Application/Booking/         # Оркестрация: хендлеры команд
│   ├── Command/                 # DTO (CreateBookingCommand, CancelBookingCommand)
│   ├── CreateBookingHandler.php
│   ├── CancelBookingHandler.php
│   ├── GetMyBookingsHandler.php
│   └── GetRoomBookingsForTodayHandler.php
│
└── Infrastructure/              # Адаптеры к внешнему миру
    ├── Booking/
    │   ├── Adapters/            # DatabaseRoomProvider, DatabaseUserProvider, WeekdayOfficeSchedule
    │   ├── Logging/FileBookingLogger.php
    │   └── Persistence/Eloquent/EloquentBookingRepository.php
    ├── Http/Controllers/        # BookingController, RoomBookingController
    ├── Http/Requests/           # FormRequest (только синтаксис)
    ├── Office/Persistence/Eloquent/Office.php
    ├── Room/Persistence/Eloquent/Room.php
    └── User/Persistence/Eloquent/User.php
```

## Бизнес-правила

1. Брони одной комнаты **не пересекаются**. «Впритык» (10:00–11:00 и 11:00–12:00) — разрешены.
2. Длительность: **15 мин – 4 ч**, шаг 15 минут.
3. Бронь укладывается в **09:00–20:00 по локальному времени офиса** комнаты.
4. Клиент присылает время в ISO 8601 с **любым смещением** → конвертируется в tz офиса.
5. Брони создаются только в **рабочие дни (пн–пт)**. Выходные блокируются через `OfficeSchedule`.
6. Отменить бронь может **только её автор**.

## Ключевые решения

- **`final readonly`** для всех Value Objects и агрегатов. Приватный конструктор.
- **Именованные конструкторы**: `Booking::reconstitute()`, `BookingSlot::fromClientTimes()`, `BookingSlot::fromUtc()`.
- **CQRS на уровне чтения**: `BookingRepository` (запись) и `BookingQueryRepository` (чтение) — разные контракты, одна реализация.
- **Домен чист от фреймворка**: в `app/Domain/` нет ни одного `use Illuminate\*`.
- **HTTP-валидация — только синтаксис**. Бизнес-инварианты — в Value Objects.
- **Защита от гонок**: `SELECT ... FOR UPDATE` + прикладной `hasOverlap()`.
- **409 Conflict** для пересечений (не 422) — это конфликт состояния, а не ошибка формата.

## Часовые пояса

- Клиент присылает ISO 8601 со своим смещением.
- Хендлер конвертирует в локальное время офиса через `DateTimeZone`.
- Все проверки идут в UTC. Храним в БД как `timestampTz`.
- **Никогда не используй `23:59:59`** — только `$start->modify('+1 day')`.

## API

| Метод    | Адрес                              | Коды                       |
|----------|------------------------------------|----------------------------|
| `GET`    | `/api/bookings`                    | 200, 401                   |
| `POST`   | `/api/bookings`                    | 201, 401, 404, 409, 422    |
| `DELETE` | `/api/bookings/{id}`               | 204, 401, 403, 404, 422    |
| `GET`    | `/api/rooms/{room}/bookings/today` | 200, 401, 404              |

## Команды

```bash
docker compose up -d --wait
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan test
docker compose exec app php vendor/bin/php-cs-fixer fix
docker compose exec app php vendor/bin/phpstan analyse
```

## Детали — в `docs/`

- `docs/architecture.md` — глубокая архитектура и слоистость
- `docs/testing.md` — стратегия тестирования
- `docs/conventions.md` — конвенции кода