<?php
/**
 * smartlab-core / forum — форум акции smart-lab.ru: комментарии, котировка, факторы.
 *
 * php scripts/forum.php --ticker SBER [--pages 2] [--page N] [--max-text 600] [--sentiment]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/SmartlabClient.php';

$usage = 'php scripts/forum.php --ticker SBER [--pages 1..10] [--page N] [--max-text 600] [--sentiment]';
[$pos, $opt] = SmartlabClient::argv($argv, ['sentiment']);
if ($pos !== []) {
    SmartlabClient::fail('forum.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = SmartlabClient::requireOpt($opt, 'ticker', $usage);
if (preg_match('~^[A-Za-z0-9][A-Za-z0-9_-]{0,19}$~', $ticker) !== 1) {
    SmartlabClient::fail("--ticker: ожидался тикер вида SBER, получено «{$ticker}»", ['usage' => $usage]);
}
$pages = SmartlabClient::optInt($opt, 'pages', 1, 1, 10);
$page = SmartlabClient::optInt($opt, 'page', 1);
$maxText = SmartlabClient::optInt($opt, 'max-text', 0, 600);
$withSentiment = SmartlabClient::optFlag($opt, 'sentiment');

$base = SmartlabClient::baseUrl();
$urlFirst = $page === null ? "{$base}/forum/{$ticker}/" : "{$base}/forum/{$ticker}/page{$page}/";
$urls = [$urlFirst];
$comments = [];
$quotes = [];
$factors = ['growth' => [], 'fall' => []];
$title = null;
$pagesTotal = null;
$seen = [];

for ($i = 0; $i < $pages; $i++) {
    if ($i > 0) {
        // Предыдущие страницы истории: page{N-1}, page{N-2}, …
        $start = $page ?? $pagesTotal;
        if ($start === null || $start - $i < 1) {
            break;
        }
        $urls[$i] = "{$base}/forum/{$ticker}/page" . ($start - $i) . '/';
    }
    $r = SmartlabClient::fetchSlow($urls[$i]);
    if ($r['status'] !== 200) {
        SmartlabClient::fail('форум: HTTP ' . $r['status'], ['url' => $urls[$i], 'ticker' => $ticker]);
    }
    $parsed = SmartlabClient::parseForumPage($r['body']);
    if ($parsed['title'] !== null && $title === null) {
        $title = $parsed['title'];
    }
    if ($parsed['quotes'] !== []) {
        $quotes = $parsed['quotes'];
    }
    if ($parsed['factors']['growth'] !== [] || $parsed['factors']['fall'] !== []) {
        $factors = $parsed['factors'];
    }
    $pagesTotal = $parsed['pages_total'] ?? $pagesTotal;
    foreach ($parsed['comments'] as $c) {
        if (isset($seen[$c['id']])) {
            continue;
        }
        $seen[$c['id']] = true;
        $c['text'] = SmartlabClient::clampText($c['text'], $maxText);
        $comments[] = $c;
    }
}

usort($comments, static fn(array $a, array $b): int => ($b['datetime'] ?? '') <=> ($a['datetime'] ?? ''));

$out = [
    'ok' => true,
    'source' => 'smart-lab.ru forum',
    'ticker' => $ticker,
    'title' => $title,
    'urls' => array_values($urls),
    'quote' => $quotes,
    'factors' => $factors,
    'pages_total' => $pagesTotal,
    'comments_fetched' => count($comments),
    'comments' => $comments,
];
if ($withSentiment) {
    $out['sentiment'] = SmartlabClient::sentiment($comments);
}
SmartlabClient::emit($out);
