<?php
/**
 * smartlab-core / sentiment — метрики сентимента по комментариям smart-lab.ru.
 *
 * Источник комментариев — один из:
 *   php scripts/sentiment.php --ticker SBER [--pages 2]
 *   php scripts/sentiment.php --id 1381374
 *   php scripts/sentiment.php --file forum.json   (вывод forum.php/topic.php)
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/SmartlabClient.php';

$usage = 'php scripts/sentiment.php (--ticker SBER [--pages N] [--page P] | --id 1381374 | --file comments.json)';
[$pos, $opt] = SmartlabClient::argv($argv);
if ($pos !== []) {
    SmartlabClient::fail('sentiment.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$ticker = SmartlabClient::optString($opt, 'ticker');
$id = SmartlabClient::optString($opt, 'id');
$file = SmartlabClient::optString($opt, 'file');
$sources = array_values(array_filter([$ticker, $id, $file]));
if (count($sources) !== 1) {
    SmartlabClient::fail('нужна ровно одна источник: --ticker, --id или --file', ['usage' => $usage]);
}

$comments = [];
$source = null;
$urls = [];

if ($ticker !== null) {
    if (preg_match('~^[A-Za-z0-9][A-Za-z0-9_-]{0,19}$~', $ticker) !== 1) {
        SmartlabClient::fail("--ticker: ожидался тикер вида SBER, получено «{$ticker}»", ['usage' => $usage]);
    }
    $pages = SmartlabClient::optInt($opt, 'pages', 1, 1, 10);
    $page = SmartlabClient::optInt($opt, 'page', 1);
    $base = SmartlabClient::baseUrl();
    $urls[] = $page === null ? "{$base}/forum/{$ticker}/" : "{$base}/forum/{$ticker}/page{$page}/";
    $pagesTotal = null;
    for ($i = 0; $i < $pages; $i++) {
        if ($i > 0) {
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
        $pagesTotal = $parsed['pages_total'] ?? $pagesTotal;
        foreach ($parsed['comments'] as $c) {
            $comments[] = $c;
        }
    }
    $source = "forum {$ticker}";
} elseif ($id !== null) {
    if (preg_match('~^\d{1,10}$~', $id) !== 1) {
        SmartlabClient::fail("--id: ожидался числовой id поста, получено «{$id}»", ['usage' => $usage]);
    }
    $url = SmartlabClient::baseUrl() . "/blog/{$id}.php";
    $urls[] = $url;
    $r = SmartlabClient::fetchSlow($url);
    if ($r['status'] !== 200) {
        SmartlabClient::fail('пост: HTTP ' . $r['status'], ['url' => $url, 'id' => $id]);
    }
    $comments = SmartlabClient::parseTopicPage($r['body'])['comments'];
    $source = "topic {$id}";
} else {
    if (!is_file((string)$file)) {
        SmartlabClient::fail("--file: файл не найден: {$file}", ['usage' => $usage]);
    }
    $data = json_decode((string)file_get_contents((string)$file), true);
    if (!is_array($data)) {
        SmartlabClient::fail("--file: не удалось прочитать JSON", ['file' => $file]);
    }
    // Вывод forum.php/topic.php: поле comments у корня или внутри topic.
    $comments = $data['comments'] ?? ($data['topic']['comments'] ?? null);
    if (!is_array($comments)) {
        SmartlabClient::fail('--file: в JSON нет массива comments (ожидается вывод forum.php или topic.php)', ['file' => $file]);
    }
    $source = 'file ' . $file;
}

SmartlabClient::emit([
    'ok' => true,
    'source' => $source,
    'urls' => $urls,
    'comments_used' => count($comments),
    'sentiment' => SmartlabClient::sentiment($comments),
]);
