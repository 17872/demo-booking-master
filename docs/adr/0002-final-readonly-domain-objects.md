# ADR-0002: `final readonly` для доменных объектов

## Статус

Accepted

## Контекст

Доменные сущности (`Booking`) и Value Objects (`BookingSlot`, `OfficeWorkingHours`)
должны гарантировать инварианты после создания. Если объект можно изменить извне —
инварианты ломаются незаметно.

Альтернативы:
1. **Обычные классы с сеттерами** — гибко, но опасно.
2. **Классы без сеттеров, но не `readonly`** — формально иммутабельны, но PHP позволяет
   изменить свойства через рефлексию или случайно.
3. **`final readonly class`** — иммутабельность на уровне языка.

## Решение

Все доменные объекты объявлены как `final readonly class` с приватным конструктором
и именованными конструкторами (`Booking::reconstitute`, `BookingSlot::fromClientTimes`,
`BookingSlot::fromUtc`).

```php
final readonly class Booking
{
    private function __construct(
        private UuidInterface $id,
        private string $roomId,
        // ...
    ) {}

    public static function reconstitute(...): self { ... }
}