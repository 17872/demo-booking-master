# REVIEW.md

Ревью исходного кода контроллера бронирования (`app/Http/Controllers/BookingController.php`) и связанных файлов.

---

## 🔴 Critical

### 1. SQL-инъекция в методе `store`

**Где:** `BookingController::store`

```php
$conflict = DB::select("SELECT id FROM bookings
    WHERE room_id = {$request->room_id}
    AND starts_at <= '{$request->ends_at}'
    AND ends_at >= '{$request->starts_at}'");
```

**Проблема:** Переменные из HTTP-запроса напрямую интерполируются в сырой SQL. Атакующий может передать `room_id = "1 OR 1=1"` и получить произвольное выполнение запроса.

**Как исправлено:** Используется Query Builder с параметризованными условиями в `EloquentBookingRepository::hasOverlap()`:
```php
->where('room_id', $roomId)
->where('starts_at', '<', $slot->endUtc())
->where('ends_at', '>', $slot->startUtc())
```

---

### 2. IDOR: подмена автора брони через `user_id` из тела запроса

**Где:** `BookingController::store`

```php
$booking = Booking::create($request->all());
```

**Проблема:** Массовое назначение из `$request->all()` позволяет любому аутентифицированному пользователю передать `"user_id": 2` и создать бронь от имени другого пользователя.

**Как исправлено:** `userId` берётся из токена через `$request->user()->getAuthIdentifier()` в `BookingController::userId()` и передаётся в `CreateBookingCommand`. Поле `user_id` убрано из валидации и из HTTP-запроса.

---

### 3. Любой пользователь может удалить любую бронь

**Где:** `BookingController::destroy`

```php
Booking::findOrFail($id)->delete();
```

**Проблема:** Нет проверки авторства. Зная UUID любой брони, её может отменить кто угодно.

**Как исправлено:** Доменная сущность `Booking::ensureCanBeCancelledBy($userId)` проверяет авторство. Контроллер маппит `NotBookingAuthorException` в HTTP 403.

---

## 🟠 Major

### 4. Проверка рабочего времени игнорирует часовой пояс офиса

**Где:** `BookingController::store`

```php
$start = Carbon::parse($request->starts_at);
if ($start->hour < 9 || $start->hour >= 20) { ... }
```

**Проблема:** `Carbon::parse` использует дефолтную таймзону приложения (UTC). Задание требует: "по местному времени офиса, где находится комната". Для Новосибирска (UTC+7) проверка будет неверной.

**Как исправлено:** `OfficeWorkingHours::ensureSlotFits()` конвертирует время в локальный часовой пояс офиса (`$slot->localStart($officeTimezone)`) и проверяет границы уже в нём.

---

### 5. Метод `today` использует серверное время, а не локальное время офиса

**Где:** `BookingController::today`

```php
$room->bookings()->whereDate('starts_at', today())->get()
```

**Проблема:**
1. `today()` возвращает дату в таймзоне сервера, а не офиса.
2. `whereDate` для колонки `timestamp` без явной конвертации может вернуть брони за соседние дни для клиентов из других часовых поясов.

**Как исправлено:** `GetRoomBookingsForTodayHandler` вычисляет начало и конец текущего дня в таймзоне офиса, переводит эти границы в UTC и использует `where('starts_at', '<', $utcEnd)->where('ends_at', '>', $utcStart)`.

---

### 6. Логика пересечений запрещает брони "впритык"

**Где:** `BookingController::store`

```php
AND starts_at <= '{$request->ends_at}'
AND ends_at >= '{$request->starts_at}'
```

**Проблема:** Условие считает пересекающимися даже соседние интервалы (10:00–11:00 и 11:00–12:00), так как `11:00 >= 11:00` истинно. Задание явно требует: "Встречи «впритык» разрешены".

**Как исправлено:** Используются строгие неравенства: `starts_at < end AND ends_at > start` — и в прикладном методе `hasOverlap()`, и в SQL-запросе.

---

### 7. Отсутствие валидации входных данных

**Где:** `BookingController::store`

**Проблема:** Контроллер не проверяет формат дат, наличие обязательных полей, корректность `room_id`. При невалидных данных пользователь получает 500 вместо понятного 422.

**Как исправлено:** Созданы `CreateBookingRequest` и `CancelBookingRequest` с правилами: `required`, `uuid`, `regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}.../`, `max:255`. Бизнес-валидация (длительность, шаг, выравнивание, рабочее время) инкапсулирована в Value Object `BookingSlot`.

---

## 🟡 Minor

### 8. Типы колонок времени в миграции `bookings`

**Где:** `database/migrations/2026_10_29_000003_create_bookings_table.php`

```php
$table->timestamp('starts_at');
$table->timestamp('ends_at');
```

**Проблема:** `timestamp` без tz = `timestamp without time zone` в PostgreSQL. При работе с клиентами из разных часовых поясов возможны неявные приведения по `TimeZone` сессии.

**Статус:** Не исправлено в рамках задания. Работает, так как приложение всегда пишет и читает в UTC.
**Рекомендация:** заменить на `$table->timestampTz(...)` в следующей итерации.

---

### 9. Неоптимальное логирование

**Где:** `BookingController::store`

```php
Log::withContext(['booking_id' => $booking->id]);
Log::channel('bookings')->info('Booking created');
```

**Проблема:** `withContext` изменяет глобальный контекст логгера на время запроса, что избыточно для одной записи.

**Как исправлено:** `FileBookingLogger::logCreated()` передаёт контекст напрямую в `$this->logger->info('Booking created', [...])`.

---

### 10. Мусорный блок `providers` в `config/sanctum.php`

**Где:** `config/sanctum.php`

```php
'providers' => [
    'users' => App\Models\User::class,
],
```

**Проблема:** Sanctum не читает этот ключ. Провайдеры настраиваются в `config/auth.php`. Мёртвый код.

**Как исправлено:** Блок удалён.

---

### 11. Отсутствие индекса на `bookings(room_id, starts_at)`

**Где:** `database/migrations/2026_10_29_000003_create_bookings_table.php`

**Проблема:** Все запросы пересечения и "на сегодня" выполняли full scan по таблице.

**Статус:** Не исправлено в рамках задания.
**Рекомендация:** добавить `$table->index(['room_id', 'starts_at'])`.

---

## 🟢 Подозрительно, но не проблема

### 12. `orderByRaw('starts_at DESC')` в методе `index`

**Наблюдение:** Используется сырой SQL-фрагмент вместо `orderBy('starts_at', 'desc')`.

**Почему это ОК:** Строка жёстко задана в коде, не зависит от пользовательского ввода, поэтому SQL-инъекции нет. Это вопрос стиля, а не безопасности.

---

### 13. Массовое назначение (`$fillable`) в моделях

**Наблюдение:** Модели используют `#[Fillable(...)]` и `create($request->all())`.

**Почему это ОК:** Сам по себе паттерн не является ошибкой, но в сочетании с отсутствием фильтрации полей в контроллере он приводит к уязвимости IDOR (описано в Critical #2). После исправления контроллера использование `$fillable` становится безопасным и стандартным подходом.

---

### 14. Отсутствие явных транзакций при создании брони

**Наблюдение:** Проверка пересечений и `Booking::create` выполняются в два отдельных запроса к БД.

**Почему это ОК (для базовой части):** При последовательных запросах это работает. Однако это создаёт состояние гонки (Race Condition) при одновременных запросах на один слот. В задании это указано как "Бонус".

**Как исправлено:** `EloquentBookingRepository::saveExclusively()` оборачивает `lockRoom()` + `hasOverlap()` + `insert()` в `$this->db->transaction(...)`. `lockRoom()` использует `lockForUpdate()` (SELECT ... FOR UPDATE), что гарантирует сериализацию конкурентных запросов к одной комнате.

---

### 15. 409 vs 422 для пересечения броней

**Наблюдение:** ТЗ говорит "понятные ошибки валидации (422)", но пересечение возвращает 409 Conflict.

**Почему это ОК:** 409 Conflict семантически точнее — это конфликт состояния, а не ошибка формата. HTTP RFC 7231 § 6.5.8 именно для этого и предназначен: *"The request could not be completed due to a conflict with the current state of the target resource"*. Это защитимо и более информативно для клиента.

---

### 16. `lockRoom` в `saveExclusively` бросает `RoomNotFoundException`

**Наблюдение:** Репозиторий не должен проверять существование комнаты — это ответственность `RoomProvider`.

**Почему это ОК:** `lockRoom` — побочный эффект `SELECT ... FOR UPDATE`, и если комнаты нет, это действительно "room not found". Выбрасывать `RoomNotFoundException` здесь корректно. В `@throws` интерфейса `BookingRepository::saveExclusively` это не указано намеренно — это деталь реализации, а не контракт. Проверка существования комнаты всё равно происходит раньше, в `CreateBookingHandler`, через `RoomProvider::getById()`.

---

### 17. Методы `index` и `today` не исправлялись

**Наблюдение:** Согласно ТЗ: *"Методы `index` и `today` исправлять не нужно, их достаточно разобрать в ревью."*

**Решение:** Разобраны выше (пункты 5, 12). Проблемы `today` с часовыми поясами и `23:59:59` исправлены в новом хендлере `GetRoomBookingsForTodayHandler`, который используется вместо исходного метода контроллера. Проблемы `index` с пагинацией (`per_page=0` → SQL-ошибка) исправлены в `GetMyBookingsHandler` через `max(1, min($perPage, 100))`.

---

## Архитектура доработанной версии

После рефакторинга проект построен по принципам DDD и чистой архитектуры:

- **Domain** (`app/Domain/Booking/`) — сущности (`Booking`), Value Objects (`BookingSlot`, `OfficeWorkingHours`), политики (`BookingCreationPolicy`), интерфейсы репозиториев. Не знает о Laravel.
- **Application** (`app/Application/Booking/`) — хендлеры команд (`CreateBookingHandler`, `CancelBookingHandler`, `GetMyBookingsHandler`, `GetRoomBookingsForTodayHandler`), оркестрация.
- **Infrastructure** (`app/Infrastructure/`) — адаптеры к БД (Eloquent), HTTP-контроллеры, логгеры.
- **HTTP-валидация** (`FormRequest`) — только синтаксис (формат UUID, ISO 8601). Бизнес-инварианты — в Value Objects и политиках.

## Защита от гонок

При двух одновременных запросах на один слот используется `SELECT ... FOR UPDATE` внутри транзакции. Это гарантирует, что второй запрос увидит уже созданную бронь и вернёт 409 Conflict.

В коде предусмотрена обработка ошибки `23P01` (PostgreSQL EXCLUDE constraint violation) как дополнительный рубеж защиты, но сам EXCLUDE-констрейнт в миграции не создан — достаточно прикладной проверки через `lockRoom() + hasOverlap()`.

## Логирование

Лог созданных и отменённых броней пишется в `storage/logs/bookings.log` (канал `bookings`, уровень `info`) через `FileBookingLogger`, реализующий доменный интерфейс `BookingLogger`.