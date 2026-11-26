# Бронирование переговорных

Сервис бронирования переговорных комнат для компании с двумя офисами (Москва и Новосибирск).
Построен по принципам **DDD** и **чистой архитектуры**: доменный слой не знает о Laravel,
HTTP-валидация отделяется от бизнес-инвариантов, инфраструктура реализует доменные интерфейсы.

## Архитектура

```
app/
├── Domain/Booking/                # Доменное ядро (без зависимостей от фреймворка)
│   ├── Booking.php                # Агрегат (final readonly, приватный конструктор)
│   ├── BookingSlot.php            # Value Object: временной слот с инвариантами
│   ├── BookingCreationPolicy.php  # Доменная политика создания брони
│   ├── OfficeWorkingHours.php     # Value Object: рабочие часы 09:00–20:00
│   ├── BookingRepository.php      # Интерфейс репозитория (запись)
│   ├── BookingQueryRepository.php # Интерфейс для CQRS-чтения
│   ├── RoomProvider.php           # Порт для получения комнаты
│   ├── UserProvider.php           # Порт для получения пользователя
│   ├── BookingLogger.php          # Порт для логирования
│   └── Exceptions/                # Типизированные доменные исключения
│
├── Application/Booking/           # Оркестрация (команды + хендлеры)
│   ├── Command/                   # DTO команд (CreateBookingCommand, CancelBookingCommand)
│   ├── CreateBookingHandler.php
│   ├── CancelBookingHandler.php
│   ├── GetMyBookingsHandler.php
│   └── GetRoomBookingsForTodayHandler.php
│
└── Infrastructure/                # Адаптеры к внешнему миру
    ├── Booking/
    │   ├── Adapters/              # Реализации портов (DatabaseRoomProvider, ...)
    │   ├── Logging/               # FileBookingLogger
    │   └── Persistence/Eloquent/  # Eloquent-модели и репозитории
    ├── Http/
    │   ├── Controllers/           # Тонкие контроллеры (маппинг HTTP → команды)
    │   └── Requests/              # FormRequest: только синтаксическая валидация
    ├── Office/Persistence/        # Eloquent-модель Office
    ├── Room/Persistence/          # Eloquent-модель Room
    └── User/Persistence/          # Eloquent-модель User
```

### Ключевые решения

- **Инкапсуляция инвариантов.** `Booking` и `BookingSlot` — `final readonly` с приватным конструктором.
  Создание только через именованные конструкторы (`Booking::reconstitute`, `BookingSlot::fromClientTimes`,
  `BookingSlot::fromUtc`). Это гарантирует, что объект не может оказаться в невалидном состоянии.
- **Разделение ответственности.** HTTP-валидация (`CreateBookingRequest`) проверяет только синтаксис
  (UUID, формат ISO 8601). Бизнес-инварианты (длительность 15 мин–4 ч, шаг 15 мин, выравнивание
  по минутам, рабочие часы) проверяются в Value Object `BookingSlot`.
- **CQRS на уровне чтения.** `BookingRepository` (запись) и `BookingQueryRepository` (чтение) —
  разные контракты, оба реализуются одним классом `EloquentBookingRepository`.
- **Временные зоны.** Клиент присылает время в ISO 8601 с любым смещением. Хендлер конвертирует его
  в локальное время офиса через `DateTimeZone`, и все проверки (рабочие часы, пересечения) идут
  уже в UTC.
- **Домен чист от фреймворка.** В `app/Domain/` нет ни одного `use Illuminate\...`.

## Запуск

Нужны Docker и Docker Compose.

```bash
docker compose up -d --wait
docker compose exec app php artisan migrate:fresh --seed
```

Первый запуск занимает несколько минут: контейнер устанавливает зависимости.
API доступно по адресу `http://localhost:8000/api`.

## Тесты

```bash
docker compose exec app php artisan test
```

Тесты идут на PostgreSQL в отдельной базе `testing`. Покрытие:

- **Unit-тесты** доменного слоя (`BookingSlot`, `Booking`, `BookingCreationPolicy`, `OfficeWorkingHours`)
- **Unit-тесты** хендлеров (`CreateBookingHandler`, `CancelBookingHandler`, `GetMyBookingsHandler`)
- **Integration-тесты** репозитория (`EloquentBookingRepositoryTest`) — включая параллельные запросы
- **Feature-тесты** HTTP-слоя (`BookingControllerTest`) — коды ответов, валидация, маппинг исключений
- **Feature-тесты правил** (`BookingRulesTest`) — все бизнес-правила на реальном API без моков

## Данные сидера

### Офисы и комнаты

| Офис        | Часовой пояс      | Комнаты                        |
|-------------|-------------------|--------------------------------|
| Москва      | `Europe/Moscow`   | Арбат, Тверская, Остоженка     |
| Новосибирск | `Asia/Novosibirsk`| Обь, Академгородок             |

ID офисов, комнат и пользователей — **UUID v4**. Чтобы узнать ID комнаты:

```bash
docker compose exec app php artisan tinker --execute="
echo \App\Infrastructure\Room\Persistence\Eloquent\Room::with('office')->get()->toJson(JSON_PRETTY_PRINT);
"
```

### Пользователи

| Пользователь | Email              | Токен        |
|--------------|--------------------|--------------|
| Анна         | `anna@example.com` | `anna-token` |
| Борис        | `boris@example.com`| `boris-token`|

Токены постоянные только для демонстрации. В базе хранится их SHA-256 хеш, как у обычного токена Sanctum.

## API

Все методы требуют заголовки:
- `Authorization: Bearer <токен>`
- `Accept: application/json`

| Метод    | Адрес                              | Что делает                                         |
|----------|------------------------------------|----------------------------------------------------|
| `GET`    | `/api/bookings`                    | Мои брони (пагинация: `page`, `per_page`)          |
| `POST`   | `/api/bookings`                    | Создать бронь                                      |
| `DELETE` | `/api/bookings/{id}`               | Отменить бронь (только автор)                      |
| `GET`    | `/api/rooms/{room}/bookings/today` | Брони комнаты на сегодня (по локальному времени)   |

### Пример: создать бронь

```bash
# Получаем UUID комнаты «Арбат»
ROOM_ID=$(docker compose exec app php artisan tinker --execute="
echo \App\Infrastructure\Room\Persistence\Eloquent\Room::where('name', 'Арбат')->first()->id;
" | tr -d '\n')

curl -X POST http://localhost:8000/api/bookings \
  -H "Authorization: Bearer anna-token" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d "{
    "room_id": "$ROOM_ID",
    "title": "Планёрка команды",
    "starts_at": "2026-11-09T10:00:00+03:00",
    "ends_at": "2026-11-09T11:00:00+03:00"
  }"
```

Обратите внимание:
- `user_id` **не передаётся** — определяется из токена
- Время можно передавать в **любом смещении** ISO 8601 — оно конвертируется в локальное время офиса
- Длительность: от 15 минут до 4 часов, шаг 15 минут
- Рабочее время офиса: 09:00–20:00 по местному времени

### Пример: получить мои брони

```bash
curl "http://localhost:8000/api/bookings?page=1&per_page=20" \
  -H "Authorization: Bearer anna-token" \
  -H "Accept: application/json"
```

Ответ:
```json
{
  "data": [
    {
      "id": "550e8400-e29b-41d4-a716-446655440000",
      "room_id": "660e8400-e29b-41d4-a716-446655440001",
      "starts_at": "2026-11-09T07:00:00+00:00",
      "ends_at": "2026-11-09T08:00:00+00:00",
      "duration_minutes": 60
    }
  ],
  "meta": { "total": 1, "page": 1, "per_page": 20 }
}
```

### Пример: отменить бронь

```bash
curl -X DELETE http://localhost:8000/api/bookings/550e8400-e29b-41d4-a716-446655440000 \
  -H "Authorization: Bearer anna-token" \
  -H "Accept: application/json"
```

Ответ: `204 No Content`.

### Пример: брони комнаты на сегодня

```bash
curl http://localhost:8000/api/rooms/660e8400-e29b-41d4-a716-446655440001/bookings/today \
  -H "Authorization: Bearer anna-token" \
  -H "Accept: application/json"
```

Ответ включает `meta.date` и `meta.timezone` — локальная дата и часовой пояс офиса.

## Правила бизнеса

- Брони одной комнаты **не пересекаются**. Встречи «впритык» (10:00–11:00 и 11:00–12:00) разрешены.
- Длительность от **15 минут до 4 часов**, шаг 15 минут (10:00, 10:15, 10:30, ...).
- Бронь целиком укладывается в рабочее время **09:00–20:00 по местному времени офиса**, где находится комната.
- Отменить бронь может **только её автор**.
- **Других ограничений на даты нет** — выходные и праздники не блокируются.
- Клиент может присылать время в **любом часовом смещении** ISO 8601 — оно корректно конвертируется в локальное время офиса.

## Коды ответов

| Код   | Когда                                                                 |
|-------|-----------------------------------------------------------------------|
| `201` | Бронь создана                                                         |
| `204` | Бронь отменена                                                        |
| `401` | Нет токена или токен невалиден                                        |
| `403` | Не автор пытается отменить бронь                                      |
| `404` | Комната или бронь не найдены                                          |
| `409` | Комната уже занята на этот слот (конфликт состояния)                  |
| `422` | Ошибка валидации (неверный формат UUID, ISO 8601, длительности, рабочих часов) |

> **Почему 409, а не 422 для пересечения?**
> 422 — это ошибка формата данных. Пересечение — это конфликт с текущим состоянием ресурса:
> данные валидны, но создать бронь нельзя, потому что слот уже занят. RFC 7231 § 6.5.8
> описывает именно такой случай.

## Защита от гонок

При двух одновременных запросах на один слот используется `SELECT ... FOR UPDATE` внутри транзакции.
Это гарантирует, что второй запрос увидит уже созданную бронь и вернёт `409 Conflict`.

В коде также предусмотрена обработка ошибки PostgreSQL `23P01` (EXCLUDE constraint violation) —
это дополнительный рубеж защиты на уровне БД, если кто-то обойдёт прикладную проверку.

## Логирование

Лог созданных и отменённых броней пишется в `storage/logs/bookings.log` (канал `bookings`, уровень `info`).
Формат записи:

```
[2026-11-09 07:00:00] local.INFO: Booking created {
    "booking_id": "550e8400-e29b-41d4-a716-446655440000",
    "room_id": "660e8400-e29b-41d4-a716-446655440001",
    "user_id": "770e8400-e29b-41d4-a716-446655440002",
    "starts_at_utc": "2026-11-09T07:00:00+00:00",
    "ends_at_utc": "2026-11-09T08:00:00+00:00",
    "duration_minutes": 60
}
```

## Документация для ревью

- [`REVIEW.md`](./REVIEW.md) — разбор проблем исходного кода с оценкой серьёзности
- [`AI_NOTES.md`](./AI_NOTES.md) — отчёт об использовании ИИ-инструментов