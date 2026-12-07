# ADR-0003: CQRS на уровне чтения

## Статус

Accepted

## Контекст

Операции записи и чтения броней имеют разные требования:
- **Запись** (`saveExclusively`) — нужна транзакция, блокировки, проверки инвариантов.
- **Чтение** (`getByAuthor`, `getByRoomAndLocalDate`) — нужны read models, пагинация,
  сортировка, оптимизация запросов.

Смешивание этих операций в одном интерфейсе приводит к «жирному» репозиторию,
который сложно оптимизировать и тестировать.

Рассматривались альтернативы:
1. **Один интерфейс `BookingRepository`** — просто, но нарушает ISP.
2. **Два интерфейса с разными реализациями** — избыточно для текущего объёма.
3. **Два интерфейса, одна реализация** — баланс между чистотой и простотой.

## Решение

Введены два интерфейса:

```php
interface BookingRepository {
    public function saveExclusively(Booking $booking): void;
    public function getById(UuidInterface $id): Booking;
    public function deleteExclusively(Booking $booking): void;
}

interface BookingQueryRepository {
    public function