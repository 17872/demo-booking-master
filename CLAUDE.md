# Claude Code

Инструкции для Claude Code.

## Перед началом работы

1. Прочитай `AI_CONTEXT.md` — там архитектура, правила, инварианты.
2. Прочитай `AGENTS.md` — там стиль кода и конвенции.
3. При необходимости — `docs/architecture.md`, `docs/testing.md`, `docs/conventions.md`.

## Команды

```bash
# Запуск проекта
docker compose up -d --wait
docker compose exec app php artisan migrate:fresh --seed

# Тесты
docker compose exec app php artisan test

# Линтеры
docker compose exec app php vendor/bin/php-cs-fixer fix
docker compose exec app php vendor/bin/phpstan analyse
```

## Ограничения

- Не меняй структуру слоёв (Domain / Application / Infrastructure) без обсуждения.
- Не добавляй зависимости от Laravel в домен.
- Не мокай `final`-классы — создавай реальные объекты.
- Не пиши `self::assertTrue(true)` — добавляй осмысленные ассерты.

## Стиль ответов

- Код — на английском, комментарии — на английском.
- Объяснения — на русском.
- Если не уверен — спроси, не предполагай.

## Чек-лист перед коммитом

- [ ] `php-cs-fixer fix` прошёл
- [ ] `phpstan analyse` без ошибок
- [ ] `php artisan test` — все тесты зелёные
- [ ] Коммит в формате Conventional Commits
- [ ] Документация обновлена (если изменилась архитектура)