<?php
/**
 * Офлайн-тесты smartlab-core: scripts/forum.php — разбор форума и CLI-контракт.
 * Сеть не трогают. Запуск: php tests/scripts/forum.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require dirname(__DIR__, 2) . '/shared/SmartlabClient.php';

$skill = dirname(__DIR__, 2);
$fixture = (string)file_get_contents($skill . '/tests/fixtures/forum_sber.html');
check($fixture !== '', 'fixture форума прочитана');

// Разбор страницы форума
$f = SmartlabClient::parseForumPage($fixture);
check(($f['title'] ?? '') === 'Сбербанк акции', 'forum: title');
check(count($f['quotes']) === 2, 'forum: две котировки');
check(($f['quotes'][0]['symbol'] ?? '') === 'MOEX.SBER', 'forum: символ котировки');
check(abs((float)($f['quotes'][0]['last'] ?? 0) - 286.27) < 0.001, 'forum: последняя цена');
check(($f['quotes'][0]['direction'] ?? '') === 'down', 'forum: направление котировки');
check(count($f['factors']['growth']) === 3, 'forum: факторы роста');
check(count($f['factors']['fall']) === 2, 'forum: факторы падения');
check(($f['factors']['growth'][0]['date'] ?? '') === '08.03.2021', 'forum: дата фактора');
check(count($f['comments']) === 2, 'forum: два комментария');
$c = $f['comments'][0];
check(is_int($c['id'] ?? null) && $c['id'] > 0, 'forum: id комментария');
check(($c['datetime'] ?? '') !== '', 'forum: datetime комментария');
check(($c['author'] ?? '') !== '', 'forum: автор комментария');
check(is_int($c['rating'] ?? null), 'forum: рейтинг комментария');
check(is_bool($c['is_repost'] ?? null), 'forum: признак репоста');
check(($f['pages_total'] ?? 0) === 14918, 'forum: pages_total из пагинации');
check(($f['last_page'] ?? false) === true, 'forum: last_page');

// CLI-контракт: отказ без сети
exec('php ' . escapeshellarg($skill . '/scripts/forum.php') . ' 2>/dev/null', $o, $rc);
check($rc === 1, 'forum.php без опций: код выхода 1');
$out = implode("\n", $o);
check(str_contains($out, '"ok": false'), 'forum.php без опций: JSON ok=false');
check(str_contains($out, '--ticker'), 'forum.php без опций: причина про --ticker');

exec('php ' . escapeshellarg($skill . '/scripts/forum.php') . ' --ticker "bad ticker" 2>/dev/null', $o2, $rc2);
check($rc2 === 1, 'forum.php с плохим тикером: код выхода 1');
check(str_contains(implode("\n", $o2), '"ok": false'), 'forum.php с плохим тикером: JSON ok=false');

exec('php ' . escapeshellarg($skill . '/scripts/forum.php') . ' --ticker SBER --pages 99 2>/dev/null', $o3, $rc3);
check($rc3 === 1, 'forum.php с pages=99: код выхода 1');

testFinish('scripts/forum');
