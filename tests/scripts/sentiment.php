<?php
/**
 * Офлайн-тесты smartlab-core: scripts/sentiment.php — метрики и режим --file.
 * Сеть не трогают. Запуск: php tests/scripts/sentiment.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require dirname(__DIR__, 2) . '/shared/SmartlabClient.php';

$skill = dirname(__DIR__, 2);

// Метрики сентимента на синтетических комментариях
$comments = [
    ['text' => 'Покупаю, дно позади, рост обеспечен! В лонг!!!', 'author' => 'a', 'datetime' => '2026-12-01T10:00:00+03:00', 'rating' => 5],
    ['text' => 'Паника, всё падает, продал всё, убыток', 'author' => 'b', 'datetime' => '2026-12-01T11:00:00+03:00', 'rating' => -2],
    ['text' => 'А почему падает?', 'author' => 'a', 'datetime' => '2026-12-02T10:00:00+03:00', 'rating' => 0],
];
$m = SmartlabClient::sentiment($comments);
check(($m['comments'] ?? 0) === 3, 'sentiment: число комментариев');
check(($m['authors'] ?? 0) === 2, 'sentiment: число авторов');
check(($m['activity_by_day']['2026-12-01'] ?? 0) === 2, 'sentiment: активность по дням');
check(($m['activity_by_day']['2026-12-02'] ?? 0) === 1, 'sentiment: активность по дням, день 2');
check(abs((float)($m['question_share'] ?? 0) - 0.333) < 0.01, 'sentiment: доля вопросов');
check(($m['rating_sum'] ?? 0) === 3, 'sentiment: сумма рейтингов');
check(($m['lexicon']['bull_hits'] ?? 0) > 0, 'sentiment: бычьи маркеры найдены');
check(($m['lexicon']['bear_hits'] ?? 0) > 0, 'sentiment: медвежьи маркеры найдены');
check(is_float($m['lexicon']['tone_index'] ?? null), 'sentiment: tone_index число');
check(($m['actions']['buy_mentions'] ?? 0) > 0, 'sentiment: слова покупок');
check(($m['actions']['sell_mentions'] ?? 0) > 0, 'sentiment: слова продаж');

$m0 = SmartlabClient::sentiment([]);
check(($m0['comments'] ?? -1) === 0, 'sentiment: пустая выборка');
check($m0['lexicon']['tone_index'] === null, 'sentiment: tone_index null без данных');

// Утилиты
check(SmartlabClient::parseCount('1.3К') === 1300, 'parseCount: К');
check(SmartlabClient::parseCount('161') === 161, 'parseCount: целое');
check(SmartlabClient::parseCount('286,27') === 286.27, 'parseCount: дробное с запятой');
check(SmartlabClient::parseCount('—') === null, 'parseCount: прочерк');
check(SmartlabClient::clampText('абвгд', 3) === 'абв…', 'clampText: усечение');
check(SmartlabClient::clampText('абв', 0) === 'абв', 'clampText: 0 — без усечения');

// CLI-контракт: режим --file работает без сети
$tmp = tempnam(sys_get_temp_dir(), 'slc');
file_put_contents($tmp, json_encode(['comments' => $comments], JSON_UNESCAPED_UNICODE));
exec('php ' . escapeshellarg($skill . '/scripts/sentiment.php') . ' --file ' . escapeshellarg($tmp) . ' 2>/dev/null', $o, $rc);
check($rc === 0, 'sentiment.php --file: код выхода 0');
$out = json_decode(implode("\n", $o), true);
check(is_array($out) && ($out['ok'] ?? false) === true, 'sentiment.php --file: JSON ok=true');
check((($out['sentiment']['comments'] ?? 0)) === 3, 'sentiment.php --file: метрики посчитаны');
unlink($tmp);

exec('php ' . escapeshellarg($skill . '/scripts/sentiment.php') . ' 2>/dev/null', $o2, $rc2);
check($rc2 === 1, 'sentiment.php без источника: код выхода 1');
check(str_contains(implode("\n", $o2), 'источник'), 'sentiment.php без источника: причина про источник');

exec('php ' . escapeshellarg($skill . '/scripts/sentiment.php') . ' --ticker SBER --id 5 2>/dev/null', $o3, $rc3);
check($rc3 === 1, 'sentiment.php с двумя источниками: код выхода 1');

exec('php ' . escapeshellarg($skill . '/scripts/sentiment.php') . ' --file /no/such/file 2>/dev/null', $o4, $rc4);
check($rc4 === 1, 'sentiment.php с несуществующим файлом: код выхода 1');

testFinish('scripts/sentiment');
