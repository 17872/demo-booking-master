# docs/domain-glossary.md

## Сущности
- **Booking** — агрегат, представляет бронь переговорной
- **BookingSlot** — Value Object, временной слот с инвариантами

## Value Objects
- **OfficeWorkingHours** — рабочие часы офиса (09:00–20:00)
- **RoomReadModel** — read model комнаты с timezone

## Порты
- **BookingRepository** — интерфейс для сохранения броней
- **RoomProvider** — интерфейс для получения комнаты
- **OfficeSchedule** — интерфейс для проверки рабочих дней

## Исключения
- **RoomAlreadyBookedException** — комната занята (→ 409)
- **OfficeIsClosedException** — офис закрыт (→ 422)