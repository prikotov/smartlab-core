<?php
/**
 * Офлайн-тесты smartlab-core: scripts/topic.php — разбор поста и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/topic.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require dirname(__DIR__, 2) . '/shared/SmartlabClient.php';

$skill = dirname(__DIR__, 2);
$fixture = (string)file_get_contents($skill . '/tests/fixtures/blog_topic.html');
check($fixture !== '', 'fixture поста прочитана');

// Разбор поста блога
$t = SmartlabClient::parseTopicPage($fixture);
check(($t['topic_id'] ?? 0) === 1381374, 'topic: topic_id');
check(is_string($t['title'] ?? null) && $t['title'] !== '', 'topic: title');
check(($t['author'] ?? '') === 'Сергей Абоймов', 'topic: автор');
check(($t['date_iso'] ?? '') === '2026-11-30 14:53', 'topic: date_iso');
check(is_int($t['votes'] ?? null), 'topic: рейтинг числом');
check(is_int($t['views'] ?? null) && $t['views'] > 1000, 'topic: просмотры числом');
check(($t['comments_total'] ?? 0) === 60, 'topic: comments_total');
check(str_contains((string)($t['text'] ?? ''), 'обманутые российские инвесторы'), 'topic: текст поста');

check(count($t['comments']) === 2, 'topic: два комментария');
$c = $t['comments'][1];
check(($c['id'] ?? 0) === 20215817, 'topic: id комментария');
check(($c['rating'] ?? null) === 13, 'topic: рейтинг комментария');
check(($c['author'] ?? '') === 'Сергей Абоймов', 'topic: автор комментария');
check(is_string($c['date_iso'] ?? null) && str_starts_with($c['date_iso'], '2026-'), 'topic: date_iso комментария');
check(is_bool($c['is_child'] ?? null), 'topic: признак ветки');

// Даты: абсолютные и относительные
check(SmartlabClient::parseRuDateTime('01 декабря 2026, 11:27') === '2026-12-01 11:27', 'даты: абсолютная');
check(SmartlabClient::parseRuDateTime('30 ноября 2026') === '2026-11-30', 'даты: без времени');
check(SmartlabClient::parseRuDateTime('не дата') === null, 'даты: мусор → null');
check(SmartlabClient::parseRuCommentDate('Сегодня в 12:42', mktime(10, 0, 0, 12, 1, 2026)) === '2026-12-01 12:42', 'даты: Сегодня');
check(SmartlabClient::parseRuCommentDate('Вчера в 15:01', mktime(10, 0, 0, 12, 1, 2026)) === '2026-11-30 15:01', 'даты: Вчера');

// CLI-контракт: отказ без сети
exec('php ' . escapeshellarg($skill . '/scripts/topic.php') . ' --id abc 2>/dev/null', $o, $rc);
check($rc === 1, 'topic.php с нечисловым id: код выхода 1');
check(str_contains(implode("\n", $o), '--id'), 'topic.php с нечисловым id: причина про --id');

exec('php ' . escapeshellarg($skill . '/scripts/topic.php') . ' 2>/dev/null', $o2, $rc2);
check($rc2 === 1, 'topic.php без опций: код выхода 1');

testFinish('scripts/topic');
