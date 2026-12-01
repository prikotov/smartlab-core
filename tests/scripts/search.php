<?php
/**
 * Офлайн-тесты smartlab-core: scripts/search.php — разбор выдачи и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/search.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require dirname(__DIR__, 2) . '/shared/SmartlabClient.php';

$skill = dirname(__DIR__, 2);
$fixture = (string)file_get_contents($skill . '/tests/fixtures/search_results.html');
check($fixture !== '', 'fixture поиска прочитана');

// Разбор выдачи поиска
$s = SmartlabClient::parseSearchPage($fixture);
check(($s['query'] ?? '') === 'дивиденды Сбер', 'search: query из формы');
check(count($s['results']) === 2, 'search: два результата');
check(($s['pages_total'] ?? 0) === 1131, 'search: pages_total из пагинации');
check(($s['section'] ?? '') === 'topics', 'search: section из пагинации');
$r = $s['results'][0];
check(is_int($r['topic_id'] ?? null) && $r['topic_id'] === 1381787, 'search: topic_id');
check(str_starts_with((string)($r['url'] ?? ''), 'https://smart-lab.ru/blog/'), 'search: url нормализован');
check(($r['date_iso'] ?? '') === '2026-12-01 11:27', 'search: date_iso');
check(($r['author'] ?? '') === 'ИИ против Рынка', 'search: автор');
check(str_contains((string)($r['snippet'] ?? ''), 'Совет трёх'), 'search: сниппет');
check(!str_contains((string)($r['snippet'] ?? ''), 'Читать дальше'), 'search: маркер кат-ссылки вычищен');
check(is_int($r['views'] ?? null), 'search: просмотры числом');
check(is_array($r['forum_tags'] ?? null) && ($r['forum_tags'][0]['ticker'] ?? '') === 'ИнтерРАО', 'search: forum_tags');

// CLI-контракт: отказ без сети
exec('php ' . escapeshellarg($skill . '/scripts/search.php') . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'search.php без опций: код выхода 1');
check(str_contains(implode("\n", $o), '--query'), 'search.php без опций: причина про --query');

exec('php ' . escapeshellarg($skill . '/scripts/search.php') . ' --query test --in nowhere 2>/dev/null', $o2, $rc2);
check($rc2 === 1, 'search.php с плохим --in: код выхода 1');

testFinish('scripts/search');
