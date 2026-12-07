# Архитектура

Проект построен по принципам **DDD** и **чистой архитектуры** с группировкой по слоям (Group by Layer).

## Слои

### Domain (`app/Domain/Booking/`)

Доменное ядро. **Не знает о Laravel, Eloquent, HTTP.** Все зависимости выражены через интерфейсы (порты).

**Ответственность:**
- Инварианты бизнеса (длительность, шаг, рабочие часы, выходные)
- Сущности и Value Objects (`Booking`, `BookingSlot`, `OfficeWorkingHours`)
- Доменные политики (`BookingCreationPolicy`)
- Исключения (`RoomNotFoundException`, `OfficeIsClosedException`, ...)
- Интерфейсы репозиториев и провайдеров

**Ключевые принципы:**
- `final readonly` для Value Objects и агрегатов
- Приватный конструктор + именованные конструкторы
- Никаких `use Illuminate\*`

### Application (`app/Application/Booking/`)

Оркестрация use cases. Хендлеры координируют работу доменных объектов, но **не содержат бизнес-логики**.

**Структура:**
- `Command/` — DTO команд (`CreateBookingCommand`, `CancelBookingCommand`)
- `*Handler.php` — хендлеры команд

**Принцип:** один хендлер = один use case. Хендлер инжектит порты из домена.

### Infrastructure (`app/Infrastructure/`)

Технические детали: работа с БД, HTTP, внешними сервисами. Реализует порты из домена.

**Структура:**
- `Booking/Adapters/` — реализации портов (`DatabaseRoomProvider`, `WeekdayOfficeSchedule`)
- `Booking/Logging/FileBookingLogger.php` — логгер
- `Booking/Persistence/Eloquent/EloquentBookingRepository.php` — репозиторий (реализует оба контракта)
- `Http/Controllers/` — тонкие контроллеры
- `Http/Requests/` — FormRequest (только синтаксическая валидация)
- `Office/`, `Room/`, `User/Persistence/Eloquent/` — Eloquent-модели

## CQRS на уровне чтения

`BookingRepository` (запись) и `BookingQueryRepository` (чтение) — разные контракты. Оба реализуются одним классом `EloquentBookingRepository`. Это позволяет в будущем разделить реализации без изменения доменного слоя.

## Временные зоны

1. Клиент присылает время в ISO 8601 с любым смещением.
2. Хендлер конвертирует в локальное время офиса через `DateTimeZone`.
3. Все проверки (рабочие часы, пересечения) идут в UTC.
4. Храним в БД как `timestampTz` (UTC).
5. При чтении — конвертируем обратно.

**Никогда не используй `23:59:59`** — только `$start->modify('+1 day')`.

## Защита от гонок

- `SELECT ... FOR UPDATE` внутри транзакции
- Прикладная проверка `hasOverlap()`
- Обработка ошибки PostgreSQL `23P01` (EXCLUDE constraint) как второй рубеж

## HTTP-коды

- **409 Conflict** для пересечений (не 422) — это конфликт состояния, а не ошибка формата (RFC 7231 § 6.5.8).
- **403** для не-автора
- **404** для не найденных сущностей
- **422** для ошибок валидации (формат, длительность, рабочие часы)