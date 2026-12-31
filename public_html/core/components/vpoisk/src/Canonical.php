<?php
namespace Vpoisk;

final class Canonical
{
    public const BASE = 'https://v-poisk.ru/';

    // Only a stored resource URI or the explicit site start may supply the path.
    private static function tags(string $uri, bool $public = true): string
    {
        return self::urlTags(self::BASE . $uri, $public);
    }

    private static function urlTags(string $url, bool $public): string
    {
        $url = str_replace(['[', ']', chr(96)], ['&#91;', '&#93;', '&#96;'],
            htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $og = '<meta property="og:url" content="' . $url . '">';
        return $public ? '<link rel="canonical" href="' . $url . '">' . "\n    " . $og : $og;
    }

    private static function path(string $uri): string
    {
        $uri = ltrim(trim($uri), '/');
        if (preg_match('~[?#\x00-\x20\\\\]|(?:^|/)\.{1,2}(?:/|$)|//~', $uri)) return '';
        return $uri;
    }

    // All news metadata shares the public URL, regardless of how the article was requested.
    public static function newsUrl($doc): string
    {
        if (!$doc || (int)$doc->get('template') !== 6 || (int)$doc->get('parent') !== 342 ||
            $doc->get('context_key') !== 'web' || !$doc->get('published') || $doc->get('deleted')) return '';
        $now = time();
        $start = $doc->get('pub_date');
        $end = $doc->get('unpub_date');
        $start = is_numeric($start) ? (int)$start : (int)strtotime((string)$start);
        $end = is_numeric($end) ? (int)$end : (int)strtotime((string)$end);
        if ($start > $now || ($end > 0 && $end <= $now)) return '';
        $uri = self::path((string)$doc->get('uri'));
        return $uri !== '' ? self::BASE . $uri : '';
    }

    public static function resource($modx): string
    {
        $doc = $modx->resource;
        if (!$doc || $doc->get('context_key') !== 'web' || !$doc->get('published') || $doc->get('deleted')) return '';
        $id = (int)$doc->get('id');
        $uri = self::path((string)$doc->get('uri'));
        require_once __DIR__ . '/StructuredData.php';
        // MODX also serves resource 1 as the error page. Never describe an error as the project.
        $public = (http_response_code() ?: 200) === 200 && !$doc->get('hide_from_menus');
        switch ((int)$doc->get('template')) {
            case 1:
            case 4:
                // Keep the existing og:url for the project and contact pages.
                $tags = self::tags($uri, false);
                if (!$public || $uri === '') return $tags;
                if ($id === 1) return $tags . StructuredData::organization();
                if ($id === 262) return $tags . StructuredData::feedback(self::BASE . $uri);
                return $tags;
            case 2:
                require_once __DIR__ . '/ReportVisibility.php';
                $row = ReportVisibility::lookup($modx, $id);
                if (!ReportVisibility::visible($row)) return '';
                $uri = self::path((string)$row['uri']);
                if ($uri === '') return '';
                // ReportMeta has already loaded the public heading from the database.
                $name = $public ? (string)$modx->getPlaceholder('vpoisk.reportHeading') : '';
                return self::tags($uri) . StructuredData::report(self::BASE . $uri, $name);
            case 3:
                if ($id === (int)$modx->getOption('site_start')) {
                    return self::tags('') . ($public ? StructuredData::organization() : '');
                }
                break;
            case 5:
                // The uncached list resolves the actual page after applying its filters.
                return $id === 342 ? '[[!+vpoisk.canonicalTags]]' : '';
            case 6:
                $url = self::newsUrl($doc);
                if ($url === '') return '';
                return self::urlTags($url, true) . ($public
                    ? StructuredData::article($url, (string)$doc->get('pagetitle')) : '');
            default:
                return '';
        }
        return $uri !== '' ? self::tags($uri) : '';
    }

    // All filter values have already been validated by VpoiskNews.
    public static function newsFeed(string $uri, string $category, string $period, string $format,
        int $page, bool $personal, bool $indexable = true): string
    {
        $path = rtrim(self::path($uri), '/');
        if ($path === '') return '';
        // A private selection or search is not a duplicate of the public list.
        if ($personal) return self::tags($path . '/', false);
        $query = array_filter(compact('category', 'period', 'format'), 'strlen');
        if ($page > 1) $query['page'] = $page;
        // Keep shareable filter URLs without declaring noindex selections canonical.
        $url = self::BASE . $path . '/';
        if ($query) $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $tags = self::urlTags($url, $indexable);
        if (!$indexable || (http_response_code() ?: 200) !== 200) return $tags;
        require_once __DIR__ . '/StructuredData.php';
        return $tags . StructuredData::newsFeed($url, $category);
    }
}
