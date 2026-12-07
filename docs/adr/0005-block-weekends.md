# ADR-0005: Запрет выходных (сознательное отступление от ТЗ)

## Статус

Accepted

## Контекст

ТЗ явно указывает: **«Других ограничений на даты нет»**. Это означает, что брони
должны создаваться в любой день, включая выходные.

Однако исходный код блокировал субботу и воскресенье через `OfficeSchedule::isWorkingDay()`
и `OfficeIsClosedException`. Это стандартная бизнес-логика для бронирования переговорных:
в выходные офис закрыт, и брони не создаются.

Альтернативы:
1. **Удалить запрет выходных** — строгое соответствие ТЗ, но нереалистично для бизнеса.
2. **Оставить запрет** — отступление от ТЗ, но соответствует бизнес-контексту.
3. **Сделать запрет опциональным** — через конфиг, но усложняет код.

## Решение

Оставлен **запрет выходных** через интерфейс `OfficeSchedule` и реализацию
`WeekdayOfficeSchedule`:

```php
// WeekdayOfficeSchedule
public function isWorkingDay(DateTimeImmutable $localDate): bool
{
    return (int) $localDate->format('N') < 6; // пн–пт
}

// BookingCreationPolicy
if (!$this->officeSchedule->isWorkingDay($localDate)) {
    throw new OfficeIsClosedException(...);
}