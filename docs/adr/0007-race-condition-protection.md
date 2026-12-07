# ADR-0007: Защита от гонок через `SELECT ... FOR UPDATE`

## Статус

Accepted

## Контекст

При двух одновременных запросах на бронирование одного слота может создаться двойная бронь.
Это классическая проблема race condition (TOCTOU — Time-of-Check to Time-of-Use).

Альтернативы:
1. **Только прикладная проверка** (`hasOverlap` перед `insert`) — не защищает от гонок.
2. **`SELECT ... FOR UPDATE`** — блокирует строку комнаты на время транзакции.
3. **EXCLUDE-констрейнт PostgreSQL** (`tstzrange` + `btree_gist`) — защита на уровне БД.
4. **Оптимистичная блокировка** (версионирование) — не подходит для броней.

## Решение

Используется **двухуровневая защита**:

### Основной уровень: `SELECT ... FOR UPDATE`

```php
$this->db->transaction(function () use ($booking): void {
    $this->lockRoom($booking->getRoomId());  // SELECT ... FOR UPDATE
    if ($this->hasOverlap($booking->getRoomId(), $booking->getSlot())) {
        throw new RoomAlreadyBookedException(...);
    }
    $this->db->table('bookings')->insert([...]);
});