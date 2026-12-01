<?php
/**
 * smartlab-core / search — поиск по блогам и сайту smart-lab.ru.
 *
 * php scripts/search.php --query "…" [--in topics|users|articles] [--pages 1] [--max-text 300]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/SmartlabClient.php';

$usage = 'php scripts/search.php --query "…" [--in topics|users|articles] [--pages 1..10] [--max-text 300]';
[$pos, $opt] = SmartlabClient::argv($argv);
if ($pos !== []) {
    SmartlabClient::fail('search.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$query = SmartlabClient::requireOpt($opt, 'query', $usage);
$in = SmartlabClient::optString($opt, 'in') ?? 'topics';
if (in_array($in, ['topics', 'users', 'articles'], true) !== true) {
    SmartlabClient::fail("--in: ожидалось topics|users|articles, получено «{$in}»", ['usage' => $usage]);
}
$pages = SmartlabClient::optInt($opt, 'pages', 1, 1, 10);
$maxText = SmartlabClient::optInt($opt, 'max-text', 0, 300);

$base = SmartlabClient::baseUrl();
$q = rawurlencode($query);
$urls = ["{$base}/search/results/?q={$q}&in={$in}"];
$results = [];
$pagesTotal = 1;
$section = 'topics';
$seen = [];

for ($i = 0; $i < $pages; $i++) {
    if ($i > 0) {
        if ($i + 1 > $pagesTotal) {
            break;
        }
        // Путь пагинации берём из ссылок первой страницы: /search/{section}/page{N}/
        $urls[$i] = "{$base}/search/{$section}/page" . ($i + 1) . "/?q={$q}";
    }
    $r = SmartlabClient::fetchSlow($urls[$i]);
    if ($r['status'] !== 200) {
        SmartlabClient::fail('поиск: HTTP ' . $r['status'], ['url' => $urls[$i], 'query' => $query]);
    }
    $parsed = SmartlabClient::parseSearchPage($r['body']);
    $pagesTotal = $parsed['pages_total'];
    $section = $parsed['section'];
    foreach ($parsed['results'] as $res) {
        if (isset($seen[$res['topic_id']])) {
            continue;
        }
        $seen[$res['topic_id']] = true;
        $res['snippet'] = SmartlabClient::clampText($res['snippet'], $maxText);
        $results[] = $res;
    }
}

SmartlabClient::emit([
    'ok' => true,
    'source' => 'smart-lab.ru search',
    'query' => $query,
    'in' => $in,
    'urls' => array_values($urls),
    'pages_total' => $pagesTotal,
    'results_fetched' => count($results),
    'results' => $results,
]);
