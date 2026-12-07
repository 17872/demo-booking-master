# Agents

Правила для ИИ-агентов, работающих с этим проектом (Laravel Boost, Cursor, Copilot, Claude Code).

## Язык

- Код, комментарии, имена переменных — **на английском**.
- Документация (`README.md`, `AI_CONTEXT.md`, `AGENTS.md`, `CLAUDE.md`, `docs/*`) — **на русском**.
- Сообщения коммитов — **на английском**, в формате Conventional Commits (`feat:`, `fix:`, `refactor:`, `test:`, `docs:`).

## Стиль кода

- **PHP 8.4**: используй `readonly`, `final`, typed properties, union types, named arguments.
- **`declare(strict_types=1)`** в каждом файле.
- **PSR-12** (контролируется `php-cs-fixer`).
- Порядок `use`: классы → интерфейсы → трейты → функции.
- Именованные аргументы при вызове конструкторов с 3+ параметрами.

## Архитектурные ограничения

- **Domain** — чистый PHP, без зависимостей от Laravel. `final readonly` для Value Objects.
- **Application** — хендлеры команд. Один хендлер = один use case.
- **Infrastructure** — адаптеры. Реализует интерфейсы из домена.
- **HTTP** — контроллеры тонкие, вся логика в хендлерах. `FormRequest` — только синтаксис.

## Тестирование

- **Unit-тесты** — на домен и хендлеры. Мокаем только интерфейсы.
- **Integration-тесты** — на репозитории. Используем `RefreshDatabase`.
- **Feature-тесты** — на HTTP-слой. `BookingRulesTest` — без моков, через реальный API.
- **Не мокай `final`-классы** — создавай реальные объекты через именованные конструкторы.
- **Не пиши `self::assertTrue(true)`** — добавляй осмысленные ассерты.
- **Используй UUID** в тестах, не строковые ID.

## Исключения

- Доменные исключения наследуются от `DomainException`.
- Каждое исключение — отдельный класс (не используй общие `ValidationException`).
- Контроллер маппит доменные исключения в HTTP-коды:
  - `RoomNotFoundException`, `UserNotFoundException`, `BookingNotFoundException` → **404**
  - `NotBookingAuthorException` → **403**
  - `RoomAlreadyBookedException` → **409**
  - `InvalidBooking*Exception`, `OutsideWorkingHoursException`, `OfficeIsClosedException` → **422**

## Линтеры

Перед коммитом:

```bash
docker compose exec app php vendor/bin/php-cs-fixer fix
docker compose exec app php vendor/bin/phpstan analyse
docker compose exec app php artisan test
```

## Что НЕ делать

- ❌ Не добавляй `use Illuminate\*` в `app/Domain/`.
- ❌ Не мокай `final`-классы — создавай реальные объекты.
- ❌ Не пиши `self::assertTrue(true)` — добавляй осмысленные ассерты.
- ❌ Не используй строковые ID (`'room-1'`) в тестах — только UUID.
- ❌ Не меняй сигнатуры доменных интерфейсов без обсуждения.
- ❌ Не используй `23:59:59` — только `$start->modify('+1 day')`.