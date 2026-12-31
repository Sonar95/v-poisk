<?php
use Vpoisk\Canonical;
use Vpoisk\NewsArticle;

if (!isset($modx)) return '';
header('Cache-Control: no-store');
try {
    require_once MODX_CORE_PATH . 'components/vpoisk/src/Canonical.php';
    require_once MODX_CORE_PATH . 'components/vpoisk/src/NewsArticle.php';

    // MODX parses the result again. Numeric entities preserve literal brackets in XML.
    $escape = static function (string $value): string {
        $value = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
        return str_replace(['[', ']', chr(96)], ['&#91;', '&#93;', '&#96;'], $value);
    };
    $plain = static function (string $html): string {
        // Only the article body. Captions, attachments and page controls are not part of the text.
        $html = preg_replace('~<(script|style|figure|figcaption|iframe|video|audio|noscript)\b[^>]*>.*?</\1\s*>~is', ' ', $html);
        $html = preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|h[1-6]|blockquote))>\s*~i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~(?:https?://|www\.)[^\s<>]+|(?<![\w.])(?:t\.me|vk\.(?:com|ru)|ok\.ru|max\.ru|wa\.me)/[^\s<>]+~iu', '', $text);
        $text = preg_replace('~[\w.+-]+@[\w.-]+\.\p{L}{2,}|(?<!\d)(?:\+7|8)(?:[\h()-]*\d){10}(?!\d)~u', '', $text);
        $text = preg_replace('~\h+~u', ' ', $text);
        return trim(preg_replace('~(?: *\R *)+~u', "\n", $text));
    };

    $now = time();
    $since = $now - 8 * 86400;
    $groups = $modx->getTableName('modResourceGroupResource');
    // Read the public catalog first, then its latest news. Never include group-restricted pages.
    $query = $modx->newQuery('modResource');
    $query->where("context_key = 'web' AND published = 1 AND deleted = 0
        AND pub_date <= $now AND (unpub_date = 0 OR unpub_date > $now)
        AND id NOT IN (SELECT document FROM $groups WHERE document IS NOT NULL)
        AND ((id = 342 AND template = 5 AND uri = 'novosti/')
          OR (parent = 342 AND template = 6 AND publishedon BETWEEN $since AND $now))");
    $query->select('id, template, parent, context_key, published, deleted, pub_date, unpub_date,
        publishedon, uri, pagetitle, content, properties');
    $query->sortby('template', 'ASC');
    $query->sortby('publishedon', 'DESC');
    $query->sortby('id', 'DESC');

    $zone = new DateTimeZone('Europe/Moscow');
    $catalog = false;
    $seen = [];
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<rss version="2.0" xmlns:yandex="http://news.yandex.ru" xmlns:media="http://search.yahoo.com/mrss/">' . "\n"
        . "<channel>\n<title>V-POISK: Новости</title>\n<link>" . Canonical::BASE . "novosti/</link>\n"
        . "<description>Новости проекта, события и сводки о поиске пропавших людей.</description>\n<language>ru</language>\n";
    $end = "</channel>\n</rss>\n";
    foreach ($modx->getIterator('modResource', $query, false) as $doc) {
        if ((int)$doc->get('id') === 342) {
            $catalog = true;
            continue;
        }
        if (!$catalog) break;
        $url = Canonical::newsUrl($doc);
        if (isset($seen[$url]) || strlen($url) > 243 ||
            !preg_match('~^https://v-poisk\.ru/novosti/[a-zA-Z0-9._-]+$~D', $url) ||
            $url === Canonical::BASE . 'novosti/rss.xml') continue;

        // Do not invent a shortened headline or make an edited article look new.
        $title = trim((string)$doc->get('pagetitle'));
        $source = (string)$doc->getContent();
        $short = trim($source) === '';
        // Use the visible message only if the editor supplied no body. Do not replace filtered text.
        if ($short) {
            $body = $plain(htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            if ($body !== preg_replace('~\h+~u', ' ', $title) || !preg_match('/[\p{L}\p{N}]/u', $body)) continue;
            $body = $title;
        } else {
            $body = $plain($source);
        }
        if ($title === '' || mb_strlen($title, 'UTF-8') > 200 || str_ends_with($title, '.') ||
            (preg_match('/\p{Lu}/u', $title) && !preg_match('/\p{Ll}/u', $title)) || $body === '') continue;
        $published = $doc->get('publishedon');
        $stamp = is_numeric($published) ? (int)$published : (int)strtotime((string)$published);
        if ($stamp < $since || $stamp > $now) continue;
        $date = (new DateTimeImmutable('@' . $stamp))->setTimezone($zone)->format(DATE_RSS);
        [$category] = NewsArticle::metadata($doc);
        $link = $escape($url);
        $item = "<item>\n<title>" . $escape($title) . "</title>\n<link>$link</link>\n"
            . '<guid isPermaLink="true">' . $link . "</guid>\n<pubDate>$date</pubDate>\n"
            . '<category>' . $escape(NewsArticle::CATEGORIES[$category]) . "</category>\n"
            . '<yandex:full-text>' . $escape($body) . "</yandex:full-text>\n</item>\n";
        // Leave room for the closing tags. Never truncate a story or the XML.
        if (strlen($xml) + strlen($item) + strlen($end) > 10000000) break;
        $seen[$url] = true;
        $xml .= $item;
    }
    if (!$query->stmt || $query->stmt->errorCode() !== '00000') throw new RuntimeException('Unavailable news query');
    return $xml . $end;
} catch (Throwable $error) {
    $modx->log(1, '[NewsRss] Feed generation failed');
    http_response_code(503);
    header('Retry-After: 300');
    exit;
}
