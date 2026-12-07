# Тестирование

## Слои тестов

### Unit-тесты

**Что тестируем:** домен и хендлеры.  
**Мокаем:** только интерфейсы.  
**Не мокаем:** `final`-классы — создаём реальные объекты через именованные конструкторы.

**Примеры:**
- `BookingSlotTest` — инварианты Value Object
- `BookingTest` — поведение агрегата
- `BookingCreationPolicyTest` — доменная политика
- `CreateBookingHandlerTest` — хендлер с моками портов

### Integration-тесты

**Что тестируем:** репозитории.  
**Используем:** `RefreshDatabase`.  
**База:** PostgreSQL в отдельной базе `testing`.

**Примеры:**
- `EloquentBookingRepositoryTest` — сохранение, чтение, пересечения, параллельные запросы

### Feature-тесты

**Что тестируем:** HTTP-слой и бизнес-правила.  
**Без моков:** `BookingRulesTest` — реальный API, реальные офисы через сиды.

**Примеры:**
- `BookingControllerTest` — коды ответов, валидация, маппинг исключений
- `BookingRulesTest` — все бизнес-правила (пересечения, длительность, рабочие часы, часовые пояса, авторство, выходные)

## Конвенции

- **Не пиши `self::assertTrue(true)`** — PHPUnit помечает такие тесты как risky. Добавляй осмысленные ассерты.
- **Используй UUID** в тестах, не строковые ID (`'room-1'`).
- **Используй `Booking::reconstitute()`**, не `Booking::create()` — это именованный конструктор.
- **Разделяй тесты по секциям** с комментариями `// ==================== Секция ====================` в больших файлах.

## Запуск

```bash
docker compose exec app php artisan test
```

## Линтеры

```bash
docker compose exec app php vendor/bin/phpstan analyse
docker compose exec app php vendor/bin/php-cs-fixer fix
```