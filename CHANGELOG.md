# Изменения

## 0.1.1 — 2026-12-05 08:35 UTC

- Хвост переноса: ссылки на несуществующий `moex-core` исправлены на `moex-iss-core` (SKILL.md ×2, references/sentiment.md). Поведение не менялось.

## 0.1.0 — 2026-12-01 11:55 UTC

hash: d03086dc7e8ab975fabdb55d73a524b0a157e06f4a493e2e7f8fc8aed6c21891

- Первый выпуск: форум акций smart-lab.ru (`forum.php`), поиск по блогам и
  сайту (`search.php`), блог-пост с комментариями (`topic.php`), метрики
  сентимента (`sentiment.php`).
- Разбор разметки LiveStreet закреплён в `shared/SmartlabClient.php` и
  снимках `tests/fixtures/`; карта URL и ограничения — `references/pages.md`.
- Методика сентимента (шкала настроения, контрарный сигнал) —
  `references/sentiment.md`; опирается на наработки навыка `social-sentiment`
  (TInvestSkills) и сужена до SmartLab.
- Проблема: описание с «: » без кавычек ломало YAML frontmatter, и pi молча
  не загружал навык (поймано тестовой сессией 2026-12-01).
- Решение: description взят в кавычки, регрессионный тест значений
  frontmatter добавлен в `tests/docs/skill-md.php`.
