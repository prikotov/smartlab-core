<?php
/**
 * smartlab-core / topic — блог-пост smart-lab.ru с комментариями.
 *
 * php scripts/topic.php --id 1381374 [--max-text 600] [--sentiment]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/SmartlabClient.php';

$usage = 'php scripts/topic.php --id 1381374 [--max-text 600] [--sentiment]';
[$pos, $opt] = SmartlabClient::argv($argv, ['sentiment']);
if ($pos !== []) {
    SmartlabClient::fail('topic.php не принимает позиционные аргументы', ['usage' => $usage]);
}
$id = SmartlabClient::requireOpt($opt, 'id', $usage);
if (preg_match('~^\d{1,10}$~', $id) !== 1) {
    SmartlabClient::fail("--id: ожидался числовой id поста, получено «{$id}»", ['usage' => $usage]);
}
$maxText = SmartlabClient::optInt($opt, 'max-text', 0, 600);
$withSentiment = SmartlabClient::optFlag($opt, 'sentiment');

$url = SmartlabClient::baseUrl() . "/blog/{$id}.php";
$r = SmartlabClient::fetchSlow($url);
if ($r['status'] !== 200) {
    SmartlabClient::fail('пост: HTTP ' . $r['status'], ['url' => $url, 'id' => $id]);
}
$topic = SmartlabClient::parseTopicPage($r['body']);
if ($topic['title'] === null && $topic['text'] === '') {
    SmartlabClient::fail('пост не найден или разметка изменилась', ['url' => $url, 'id' => $id]);
}
$topic['text'] = SmartlabClient::clampText($topic['text'], $maxText);
foreach ($topic['comments'] as &$c) {
    $c['text'] = SmartlabClient::clampText($c['text'], $maxText);
}
unset($c);

$out = [
    'ok' => true,
    'source' => 'smart-lab.ru blog',
    'url' => $url,
    'topic' => $topic,
    'comments_fetched' => count($topic['comments']),
];
if ($withSentiment) {
    $out['sentiment'] = SmartlabClient::sentiment($topic['comments']);
}
SmartlabClient::emit($out);
