# ADR-0006: `timestampTz` в миграции `bookings`

## Статус

Accepted

## Контекст

Исходная миграция использовала `$table->timestamp('starts_at')` — это `timestamp without time zone`
в PostgreSQL. При работе с временными зонами это приводит к неявным приведениям по `TimeZone`
сессии, что может вызвать ошибки при смене временной зоны сервера или при работе с несколькими
офисами в разных часовых поясах.

Альтернативы:
1. **`timestamp` (без tz)** — как в исходном коде. Работает, если приложение всегда пишет
   и читает в UTC, но хрупко.
2. **`timestampTz` (с tz)** — явное хранение временной зоны. Более корректно.
3. **`integer` (Unix timestamp)** — проще, но менее читаемо в БД.

## Решение

Используется **`timestampTz`**:

```php
Schema::create('bookings', function (Blueprint $table) {
    // ...
    $table->timestampTz('starts_at');
    $table->timestampTz('ends_at');
    // ...
});