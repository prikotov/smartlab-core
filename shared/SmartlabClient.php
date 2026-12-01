<?php
/**
 * Общий клиент smartlab-core: HTTP, разбор страниц smart-lab.ru, метрики сентимента.
 * PHP 8.4+, ext-curl, mbstring. Без composer.
 *
 * Контракт разбора: на вход — HTML страницы, на выход — массив полей.
 * Страницы могут меняться; тесты fixtures держат известную разметку.
 */
declare(strict_types=1);

final class SmartlabClient
{
    public const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    public const HOST = 'https://smart-lab.ru';
    public const PAUSE_US = 500000;

    /** Бычьи маркеры текста (грубый лексикон; см. references/sentiment.md). */
    public const BULL_WORDS = [
        'рост', 'растет', 'растёт', 'растущ', 'бык', 'бычий', 'отскок', 'отскоч',
        'покупа', 'куплю', 'купил', 'докупа', 'докуплю', 'лонг', 'вверх',
        'целевая', 'перспектив', 'дешев', 'дно', 'откуп', 'дивиденд', 'прибыл',
        'рекорд', 'хорош', 'сильн', 'улучш', 'прорыв', 'максимум', 'надежд', 'радует',
    ];

    /** Медвежьи маркеры текста. */
    public const BEAR_WORDS = [
        'падает', 'падени', 'падал', 'медвед', 'медвежий', 'шорт', 'продал', 'продаю', 'продам',
        'снижен', 'убыток', 'убыточ', 'хуже', 'слаб', 'риск', 'паник', 'страх', 'кризис',
        'слив', 'обвал', 'просадк', 'минус', 'дешевеет', 'негатив', 'угроз', 'штраф',
        'санкци', 'дефолт', 'банкрот', 'вниз', 'разор', 'разочарован',
    ];

    /** Слова действий: что автор делает с бумагой. */
    public const BUY_WORDS = ['покупа', 'куплю', 'купил', 'докупа', 'докуплю', 'в лонг', 'взял лонг', 'открыл лонг'];
    public const SELL_WORDS = ['продал', 'продаю', 'продам', 'сократил', 'вышел', 'закрыл лонг', 'в шорт', 'сбросил', 'избавил'];
    public const HOLD_WORDS = ['держу', 'в портфеле', 'не продаю', 'хожд'];

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** Базовый URL; переопределение нужно только localhost-фикстурам тестов. */
    public static function baseUrl(): string
    {
        $v = getenv('SMARTLAB_CORE_BASE_URL');
        return rtrim(is_string($v) && $v !== '' ? $v : self::HOST, '/');
    }

    public static function pauseUs(): int
    {
        $v = getenv('SMARTLAB_CORE_PAUSE_US');
        return is_string($v) && preg_match('~^\d+$~', $v) === 1 ? (int)$v : self::PAUSE_US;
    }

    /** GET через curl; gzip распаковывается curl или по магии тела. */
    public static function fetch(string $url, int $timeout = 60): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => self::UA,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        unset($ch);
        if (!is_string($body)) {
            return ['body' => $err, 'status' => 0];
        }
        if (str_starts_with($body, "\x1f\x8b")) {
            $un = gzdecode($body);
            if ($un !== false) {
                $body = $un;
            }
        }
        return ['body' => $body, 'status' => $status];
    }

    /** GET с паузой после запроса — вежливый обход нескольких страниц. */
    public static function fetchSlow(string $url, int $timeout = 60): array
    {
        $r = self::fetch($url, $timeout);
        usleep(self::pauseUs());
        return $r;
    }

    public static function normUrl(string $href): string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (str_starts_with($href, '//')) {
            return 'https:' . $href;
        }
        if (preg_match('~^https?://~i', $href) === 1) {
            return $href;
        }
        return self::baseUrl() . '/' . ltrim($href, '/');
    }

    /** HTML → текст: переводы строк от <br>/<p>, сущности декодируются. */
    public static function htmlToText(string $html): string
    {
        $s = preg_replace('~<br\s*/?>~iu', "\n", $html) ?? $html;
        $s = preg_replace('~</p>|</div>|</li>|</blockquote>~iu', "\n", $s) ?? $s;
        $s = preg_replace('~<[^>]+>~u', '', $s) ?? $s;
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = preg_split('/\r\n|\r|\n/', $s) ?? [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('~\s+~u', ' ', $line) ?? '');
            if ($line !== '') {
                $out[] = $line;
            }
        }
        $text = implode("\n", $out);
        $text = preg_replace('~\(\s*(?:\s*<[^>]+>\s*)*Читать дальше\s*\)~iu', '', $text) ?? $text;
        $text = preg_replace('~\(\s*Читать дальше\s*\)~iu', '', $text) ?? $text;
        return trim($text);
    }

    /** Усечение текста до N символов с многоточием; 0 — без усечения. */
    public static function clampText(string $text, int $max): string
    {
        if ($max <= 0 || mb_strlen($text) <= $max) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $max)) . '…';
    }

    /** «01 декабря 2026, 11:27» → «2026-12-01 11:27»; нераспознанное — null. */
    public static function parseRuDateTime(string $s): ?string
    {
        $s = trim(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $months = [
            'января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4, 'мая' => 5, 'июня' => 6,
            'июля' => 7, 'августа' => 8, 'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12,
        ];
        if (preg_match('~^(\d{1,2})\s+(\S+)\s+(\d{4})(?:,\s*(\d{1,2}):(\d{2}))?$~u', $s, $m) !== 1) {
            return null;
        }
        $mon = $months[mb_strtolower($m[2])] ?? null;
        if ($mon === null) {
            return null;
        }
        $date = sprintf('%04d-%02d-%02d', (int)$m[3], $mon, (int)$m[1]);
        return isset($m[4]) && $m[4] !== '' ? $date . sprintf(' %02d:%s', (int)$m[4], $m[5]) : $date;
    }

    /** «1.3К» → 1300; «161» → 161; «286,27» → 286.27; прочее — null. */
    public static function parseCount(string $s): int|float|null
    {
        $s = trim(str_replace(["\xc2\xa0", ' '], '', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($s === '' || $s === '—') {
            return null;
        }
        $mult = 1.0;
        if (preg_match('~^([\d.,]+)([кkмm])$~iu', $s, $m) === 1) {
            $s = $m[1];
            $mult = in_array(mb_strtolower($m[2]), ['к', 'k'], true) ? 1000.0 : 1000000.0;
        }
        $s = str_replace(',', '.', $s);
        if (preg_match('~^\d+(\.\d+)?$~', $s) !== 1) {
            return null;
        }
        $v = (float)$s * $mult;
        return fmod($v, 1.0) === 0.0 ? (int)$v : $v;
    }

    /**
     * Дата комментария блога: «Сегодня в 12:42», «Вчера в 15:01» или абсолютная.
     * Относительные даты разрешаются по часам сервера; дата — без года-времени TZ.
     */
    public static function parseRuCommentDate(string $s, ?int $nowTs = null): ?string
    {
        $s = trim(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $now = $nowTs ?? time();
        if (preg_match('~^(Сегодня|Вчера)\s+в\s+(\d{1,2}):(\d{2})$~u', $s, $m) === 1) {
            $day = $m[1] === 'Сегодня' ? 0 : -86400;
            return date('Y-m-d H:i', $now + $day - (date('H', $now) * 3600) - (date('i', $now) * 60)
                + ((int)$m[2]) * 3600 + ((int)$m[3]) * 60);
        }
        return self::parseRuDateTime(str_replace(' в ', ', ', $s));
    }

    /** Разбор аргументов: позиционные + --key value + флаги. */
    public static function argv(array $argv, array $flags = []): array
    {
        $opt = [];
        $pos = [];
        $n = count($argv);
        for ($i = 1; $i < $n; $i++) {
            $a = $argv[$i];
            if (str_starts_with($a, '--')) {
                $k = substr($a, 2);
                if (in_array($k, $flags, true)) {
                    $opt[$k] = true;
                } else {
                    $next = $argv[$i + 1] ?? '';
                    $opt[$k] = str_starts_with((string)$next, '--') ? '' : $next;
                    if ($opt[$k] !== '') {
                        $i++;
                    }
                }
            } else {
                $pos[] = $a;
            }
        }
        return [$pos, $opt];
    }

    public static function optString(array $opt, string $key): ?string
    {
        $v = $opt[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function optFlag(array $opt, string $key): bool
    {
        return ($opt[$key] ?? false) === true;
    }

    public static function optInt(array $opt, string $key, int $min, ?int $default = null, ?int $max = null): ?int
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $range = $max === null ? "целое ≥ {$min}" : "целое {$min}…{$max}";
        if (preg_match('~^-?\d+$~', $v) !== 1 || (int)$v < $min || ($max !== null && (int)$v > $max)) {
            self::fail("--{$key}: ожидалось {$range}, получено «{$v}»");
        }
        return (int)$v;
    }

    public static function requireOpt(array $opt, string $key, string $usage): string
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            self::fail("нужна опция --{$key}", ['usage' => $usage]);
        }
        return $v;
    }

    /** Печать результата: JSON в stdout, код выхода 0/1. */
    public static function emit(array $json, int $exit = 0): never
    {
        echo json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        exit($exit);
    }

    /** Отказ: причина в stderr и в JSON (ok=false, error), код выхода 1. */
    public static function fail(string $error, array $extra = [], int $exit = 1): never
    {
        fwrite(STDERR, 'error: ' . $error . "\n");
        self::emit(['ok' => false, 'error' => $error] + $extra, $exit);
    }

    // ------------------------------------------------------------------
    // Разбор страниц
    // ------------------------------------------------------------------

    /**
     * Страница форума акции: /forum/{TICKER}/ и её страницы /page{N}/.
     * Поля: title, quotes[], factors{growth,fall}, comments[], pages_total, last_page.
     */
    public static function parseForumPage(string $html): array
    {
        $title = null;
        if (preg_match('~<h1>([^<]+)</h1>~', $html, $m) === 1) {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $quotes = [];
        preg_match_all('~<span class="temp_micex_info_item" symbol="([^"]+)">(.*?)</span>\s*(?=<span class="temp_micex_info_item"|</div>)~s', $html, $qm, PREG_SET_ORDER);
        foreach ($qm as $q) {
            $inner = $q[2];
            $label = preg_match('~^\s*([^:<]+):~u', strip_tags($inner), $lm) === 1 ? trim($lm[1]) : null;
            $last = preg_match('~<span class="last">([\d\s.,]+)</span>~', $inner, $lm) === 1
                ? self::parseCount($lm[1]) : null;
            $dir = null;
            $change = null;
            if (preg_match('~<i class="(up|down)[^"]*change">\s*([+-][\d.,%]+)\s*</i>~', $inner, $cm) === 1) {
                $dir = $cm[1];
                $change = trim($cm[2]);
            }
            $quotes[] = ['symbol' => $q[1], 'label' => $label, 'last' => $last, 'change' => $change, 'direction' => $dir];
        }

        $factors = ['growth' => [], 'fall' => []];
        foreach (['growth' => 'stock-factors__growth', 'fall' => 'stock-factors__fall'] as $key => $cls) {
            if (preg_match('~<ul class="' . $cls . '">(.*?)</ul>~s', $html, $um) !== 1) {
                continue;
            }
            preg_match_all('~<li class="' . $cls . '-item">\s*(.*?)\s*<span>\(([^)]*)\)</span>\s*</li>~s', $um[1], $im, PREG_SET_ORDER);
            foreach ($im as $it) {
                $factors[$key][] = [
                    'text' => self::htmlToText($it[1]),
                    'date' => trim($it[2]),
                ];
            }
        }

        $comments = self::parseForumComments($html);

        $pagesTotal = null;
        preg_match_all('~/forum/[A-Za-z0-9_-]+/page(\d+)/~', $html, $pm);
        foreach ($pm[1] as $p) {
            $pagesTotal = max($pagesTotal ?? 0, (int)$p);
        }

        return [
            'title' => $title,
            'quotes' => $quotes,
            'factors' => $factors,
            'comments' => $comments,
            'pages_total' => $pagesTotal,
            'last_page' => str_contains($html, 'last-page="true"'),
        ];
    }

    /** Комментарии форума (li.cm_wrap). */
    public static function parseForumComments(string $html): array
    {
        preg_match_all('~<li\s+class="cm_wrap[^>]*>.*?(?=<li\s+class="cm_wrap|</ol>)~s', $html, $cm);
        $comments = [];
        foreach ($cm[0] as $chunk) {
            $id = preg_match('~data-id="(\d+)"~', $chunk, $m) === 1 ? (int)$m[1] : null;
            if ($id === null) {
                continue;
            }
            $parentId = preg_match('~data-pid="(\d+)"~', $chunk, $m) === 1 ? (int)$m[1] : null;
            $author = null;
            $authorUrl = null;
            if (preg_match('~<a class="a_name[^"]*"\s+href="([^"]+)"[^>]*>([^<]+)</a>~u', $chunk, $m) === 1) {
                $authorUrl = self::normUrl($m[1]);
                $author = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $datetime = preg_match('~<time datetime="([^"]+)"~', $chunk, $m) === 1 ? $m[1] : null;
            $text = '';
            if (preg_match('~<div class="text">(.*?)</div><div class="cm_ftr">~s', $chunk, $m) === 1) {
                $text = self::htmlToText($m[1]);
            }
            $rating = null;
            if (preg_match('~<a class="cm_mrk[^"]*"[^>]*>\s*([+-]?\s*\d+)\s*</a>~u', $chunk, $m) === 1) {
                $rating = (int)str_replace(' ', '', $m[1]);
            }
            $comments[] = [
                'id' => $id,
                'parent_id' => $parentId,
                'author' => $author,
                'author_url' => $authorUrl,
                'datetime' => $datetime,
                'text' => $text,
                'rating' => $rating,
                'is_repost' => str_contains($text, 'Авто-репост'),
            ];
        }
        return $comments;
    }

    /**
     * Страница выдачи поиска: /search/results/, /search/topics/page{N}/.
     * Поля: query, results[], pages_total, section.
     */
    public static function parseSearchPage(string $html): array
    {
        $query = null;
        if (preg_match('~<input type="text" value="([^"]*)" name="q"~', $html, $m) === 1) {
            $query = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $results = [];
        preg_match_all('~<!-- Topic --><div class="topic\b[^>]*tid="(\d+)"[^>]*>(.*?)<!-- /Topic -->~s', $html, $tm, PREG_SET_ORDER);
        $rank = 0;
        foreach ($tm as $t) {
            $chunk = $t[2];
            $url = null;
            $title = null;
            if (preg_match('~<h2 class="title[^"]*">\s*<a href="([^"]+)"[^>]*>(.*?)</a>\s*</h2>~s', $chunk, $m) === 1) {
                $url = self::normUrl($m[1]);
                $title = self::htmlToText($m[2]);
            }
            $dateRaw = preg_match('~<li class="date">([^<]+)</li>~', $chunk, $m) === 1 ? trim($m[1]) : null;
            $author = null;
            $authorUrl = null;
            if (preg_match('~<li class="author"><a[^>]*href="([^"]+)"[^>]*>([^<]+)</a>~u', $chunk, $m) === 1) {
                $authorUrl = self::normUrl($m[1]);
                $author = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $snippet = '';
            if (preg_match('~<div class="content">(.*?)(?=<ul class="voting)~s', $chunk, $m) === 1) {
                $snippet = self::htmlToText($m[1]);
            }
            $votes = preg_match('~title="всего проголосовало: (-?\d+)"~u', $chunk, $m) === 1 ? (int)$m[1] : null;
            $comments = preg_match('~class="comments-total">.*?<span class="red">\s*(\d+)\s*</span>~s', $chunk, $m) === 1 ? (int)$m[1] : null;
            $views = preg_match('~class="views-span" title="Просмотрели ([^"]+)"~u', $chunk, $m) === 1
                ? self::parseCount($m[1]) : null;
            $forumTags = [];
            if (preg_match('~<ul class="forum_tags">(.*?)</ul>~s', $chunk, $tm2) === 1) {
                preg_match_all('~<a href="([^"]+)"[^>]*>([^<]+)</a>~u', $tm2[1], $tags, PREG_SET_ORDER);
                foreach ($tags as $tag) {
                    $forumTags[] = ['url' => self::normUrl($tag[1]), 'ticker' => trim($tag[2])];
                }
            }
            $results[] = [
                'rank' => $rank++,
                'topic_id' => (int)$t[1],
                'url' => $url,
                'title' => $title,
                'date' => $dateRaw,
                'date_iso' => $dateRaw !== null ? self::parseRuDateTime($dateRaw) : null,
                'author' => $author,
                'author_url' => $authorUrl,
                'snippet' => $snippet,
                'votes' => $votes,
                'comments' => $comments,
                'views' => $views,
                'forum_tags' => $forumTags,
            ];
        }

        $pagesTotal = 1;
        $section = 'topics';
        preg_match_all('~/search/([a-z]+)/page(\d+)/~', $html, $pm, PREG_SET_ORDER);
        foreach ($pm as $p) {
            $section = $p[1];
            $pagesTotal = max($pagesTotal, (int)$p[2]);
        }

        return ['query' => $query, 'results' => $results, 'pages_total' => $pagesTotal, 'section' => $section];
    }

    /**
     * Страница блог-поста: /blog/{ID}.php.
     * Поля: topic_id, title, date, author, text, votes, views, comments_total, comments[].
     */
    public static function parseTopicPage(string $html): array
    {
        $block = null;
        if (preg_match('~<!-- Topic --><div class="topic\b[^>]*tid="(\d+)"[^>]*>(.*)$~s', $html, $m) === 1) {
            $topicId = (int)$m[1];
            $block = $m[2];
            $cut = strpos($block, '<!-- /Topic -->');
            if ($cut !== false) {
                $block = substr($block, 0, $cut);
            }
        } else {
            $topicId = null;
            $block = $html;
        }

        $title = null;
        if (preg_match('~<h1 class="title[^"]*"[^>]*>\s*(?:<span>)?(.*?)(?:</span>)?\s*</h1>~s', $block, $m) === 1) {
            $title = self::htmlToText($m[1]);
        } elseif (preg_match('~<title>(.*?)</title>~s', $html, $m) === 1) {
            $title = self::htmlToText($m[1]);
        }

        $dateRaw = preg_match('~<li class="date">([^<]+)</li>~', $block, $m) === 1 ? trim($m[1]) : null;
        $author = null;
        $authorUrl = null;
        if (preg_match('~<li class="author"><a[^>]*href="([^"]+)"[^>]*>([^<]+)</a>~u', $block, $m) === 1) {
            $authorUrl = self::normUrl($m[1]);
            $author = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $text = '';
        if (preg_match('~<div class="content">(.*?)(?=<ul class="voting|<div class="ya-share|<!-- /Topic -->|<div class="comments")~s', $block, $m) === 1) {
            $text = self::htmlToText($m[1]);
        }
        $votes = preg_match('~title="всего проголосовало: (-?\d+)"~u', $html, $m) === 1 ? (int)$m[1] : null;
        $views = preg_match('~title="Просмотрели ([^"]+)"~u', $html, $m) === 1 ? self::parseCount($m[1]) : null;
        $commentsTotal = preg_match('~<div class="comments_total">(\d+)~', $html, $m) === 1 ? (int)$m[1] : null;

        return [
            'topic_id' => $topicId,
            'title' => $title,
            'date' => $dateRaw,
            'date_iso' => $dateRaw !== null ? self::parseRuDateTime($dateRaw) : null,
            'author' => $author,
            'author_url' => $authorUrl,
            'text' => $text,
            'votes' => $votes,
            'views' => $views,
            'comments_total' => $commentsTotal,
            'comments' => self::parseTopicComments($html),
        ];
    }

    /** Комментарии блог-поста (div.comment с id="comment_id_…"). */
    public static function parseTopicComments(string $html): array
    {
        preg_match_all('~<div class="comment[^"]*bluid_\d+[^"]*"[^>]*id="comment_id_(\d+)"[^>]*>.*?(?=<div class="comment[^"]*bluid_\d+[^"]*"[^>]*id="comment_id_|<div id="pagination")~s', $html, $cm, PREG_SET_ORDER);
        $comments = [];
        foreach ($cm as $c) {
            $headLen = (int)strpos($c[0], '>');
            $head = substr($c[0], 0, $headLen + 1);
            $rating = null;
            if (preg_match('~<div class="voting (?:positive |negative )?[^"]*"><div class="total"><a[^>]*>([+-]?\d+)</a>~s', $c[0], $m) === 1) {
                $rating = (int)$m[1];
            }
            $text = '';
            if (preg_match('~<div id="comment_content_id_\d+" class="content[^"]*"><div class="text">(.*?)</div></div>~s', $c[0], $m) === 1) {
                $text = self::htmlToText($m[1]);
            }
            $author = null;
            $authorUrl = null;
            if (preg_match('~<div class="author"><a href="([^"]+)"[^>]*>([^<]+)</a>~u', $c[0], $m) === 1) {
                $authorUrl = self::normUrl($m[1]);
                $author = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            $dateRaw = preg_match('~<li class="date">([^<]+)</li>~', $c[0], $m) === 1 ? trim($m[1]) : null;
            $comments[] = [
                'id' => (int)$c[1],
                'is_child' => str_contains($head, 'comment_child'),
                'author' => $author,
                'author_url' => $authorUrl,
                'date' => $dateRaw,
                'date_iso' => $dateRaw !== null ? self::parseRuCommentDate($dateRaw) : null,
                'text' => $text,
                'rating' => $rating,
                'is_repost' => str_contains($text, 'Авто-репост'),
            ];
        }
        return $comments;
    }

    // ------------------------------------------------------------------
    // Сентимент: числовые метрики по комментариям
    // ------------------------------------------------------------------

    /**
     * Метрики настроения по комментариям [{text, author, datetime|date, rating}].
     * Грубые индексы — для ориентира; интерпретация — в references/sentiment.md.
     */
    public static function sentiment(array $comments): array
    {
        $n = count($comments);
        $byAuthor = [];
        $byDay = [];
        $words = 0;
        $questions = 0;
        $exclamations = 0;
        $capsWords = 0;
        $ratingSum = 0;
        $ratingN = 0;
        $bull = 0;
        $bear = 0;
        $buy = 0;
        $sell = 0;
        $hold = 0;
        $withLinks = 0;
        $reposts = 0;

        foreach ($comments as $c) {
            $text = (string)($c['text'] ?? '');
            $low = mb_strtolower($text);
            $author = (string)($c['author'] ?? '—');
            $byAuthor[$author] = ($byAuthor[$author] ?? 0) + 1;
            $date = null;
            foreach (['date_iso', 'datetime', 'date'] as $k) {
                if (!empty($c[$k]) && is_string($c[$k])) {
                    $date = substr($c[$k], 0, 10);
                    break;
                }
            }
            if ($date !== null && preg_match('~^\d{4}-\d{2}-\d{2}$~', $date) === 1) {
                $byDay[$date] = ($byDay[$date] ?? 0) + 1;
            }
            $w = preg_split('~\s+~u', $text) ?: [];
            $words += count($w);
            if (str_contains($text, '?')) {
                $questions++;
            }
            if (str_contains($text, '!')) {
                $exclamations++;
            }
            foreach ($w as $one) {
                if (mb_strlen($one) >= 4 && preg_match('~^\p{Lu}+~u', $one) === 1) {
                    $capsWords++;
                }
            }
            if (isset($c['rating']) && is_int($c['rating'])) {
                $ratingSum += $c['rating'];
                $ratingN++;
            }
            foreach (self::BULL_WORDS as $word) {
                $bull += mb_substr_count($low, $word);
            }
            foreach (self::BEAR_WORDS as $word) {
                $bear += mb_substr_count($low, $word);
            }
            foreach (self::BUY_WORDS as $word) {
                $buy += mb_substr_count($low, $word);
            }
            foreach (self::SELL_WORDS as $word) {
                $sell += mb_substr_count($low, $word);
            }
            foreach (self::HOLD_WORDS as $word) {
                $hold += mb_substr_count($low, $word);
            }
            if (str_contains($text, 'http') || str_contains($text, 'www.')) {
                $withLinks++;
            }
            if (($c['is_repost'] ?? false) === true) {
                $reposts++;
            }
        }

        ksort($byDay);
        arsort($byAuthor);
        $tone = ($bull + $bear) > 0 ? round(($bull - $bear) / ($bull + $bear), 3) : null;

        return [
            'comments' => $n,
            'authors' => count($byAuthor),
            'top_authors' => array_slice($byAuthor, 0, 5, true),
            'activity_by_day' => $byDay,
            'days' => count($byDay),
            'avg_words' => $n > 0 ? round($words / $n, 1) : null,
            'question_share' => $n > 0 ? round($questions / $n, 3) : null,
            'exclamation_share' => $n > 0 ? round($exclamations / $n, 3) : null,
            'caps_words_per_comment' => $n > 0 ? round($capsWords / $n, 2) : null,
            'rating_sum' => $ratingN > 0 ? $ratingSum : null,
            'rating_avg' => $ratingN > 0 ? round($ratingSum / $ratingN, 2) : null,
            'rating_comments' => $ratingN,
            'lexicon' => ['bull_hits' => $bull, 'bear_hits' => $bear, 'tone_index' => $tone],
            'actions' => ['buy_mentions' => $buy, 'sell_mentions' => $sell, 'hold_mentions' => $hold],
            'link_share' => $n > 0 ? round($withLinks / $n, 3) : null,
            'repost_share' => $n > 0 ? round($reposts / $n, 3) : null,
        ];
    }
}
