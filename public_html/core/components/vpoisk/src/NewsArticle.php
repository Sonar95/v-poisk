<?php
namespace Vpoisk;

require_once __DIR__ . '/StructuredData.php';

/** The story, the social preview and JSON-LD use the same public news metadata. */
final class NewsArticle
{
    public const CATEGORIES = [
        'project' => 'Новости проекта',
        'reports' => 'Сводки',
        'events' => 'События',
        'useful' => 'Полезное',
    ];
    private const COVER = [
        'url' => 'https://v-poisk.ru/assets/theme/images/og-image.jpg',
        'type' => 'image/jpeg', 'width' => 1200, 'height' => 630,
        'alt' => 'V-POISK — Поиск пропавших людей',
    ];

    public static function metadata($article): array
    {
        $data = $article->getProperties('vpoisknews');
        $category = trim((string)$article->getTVValue('news_category'));
        if (!isset(self::CATEGORIES[$category])) $category = $data['category'] ?? 'project';
        if (!isset(self::CATEGORIES[$category])) $category = 'project';
        $media = is_array($data['media'] ?? null) ? $data['media'] : [];
        // The primary photo TV can override the first uploaded photo, including on older stories.
        $photo = trim((string)$article->getTVValue('news_photo'));
        if ($photo !== '' && !str_starts_with($photo, '//')) {
            if (!preg_match('~^https?://~i', $photo)) $photo = '/' . ltrim($photo, '/');
            foreach ($media as $index => $file) {
                if (($file['kind'] ?? '') === 'photo') { unset($media[$index]); break; }
            }
            array_unshift($media, ['url'=>$photo, 'kind'=>'photo', 'alt'=>$article->get('pagetitle')]);
        }
        return [$category, $media];
    }

    private static function photo(string $src, string $alt): ?array
    {
        $src = trim($src);
        if ($src === '' || str_starts_with($src, '//') || strpbrk($src, "\\\r\n\0") !== false) return null;
        $parts = parse_url($src);
        if (!$parts || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return null;
        $path = rawurldecode($parts['path'] ?? '');
        if (preg_match('~[\x00-\x1f\\\\]|(?:^|/)\.{1,2}(?:/|$)~', $path)) return null;
        $host = strtolower($parts['host'] ?? '');
        if ($host && $host !== 'v-poisk.ru' && $host !== 'www.v-poisk.ru') {
            // External HTTPS images may be referenced by the editor. Never fetch them in PHP.
            if (($parts['scheme'] ?? '') !== 'https' || !filter_var($src, FILTER_VALIDATE_URL)) return null;
            return ['url'=>$src, 'alt'=>$alt];
        }
        if (isset($parts['scheme']) && !in_array($parts['scheme'], ['http', 'https'], true)) return null;
        $path = ltrim($path, '/');
        if (!str_starts_with($path, 'assets/images/')) return null;
        $file = realpath(MODX_BASE_PATH . $path);
        $dir = realpath(MODX_BASE_PATH . 'assets/images');
        if (!$file || !$dir || !str_starts_with($file, $dir . '/') || !is_file($file)) return null;
        $size = @getimagesize($file);
        if (!$size || !in_array($size['mime'], ['image/jpeg','image/png','image/webp','image/gif'], true)) return null;
        $url = Canonical::BASE . implode('/', array_map('rawurlencode', explode('/', $path)));
        return ['url'=>$url, 'type'=>$size['mime'], 'width'=>$size[0], 'height'=>$size[1], 'alt'=>$alt];
    }

    private static function time($value): int
    {
        return is_numeric($value) ? (int)$value : (int)strtotime((string)$value);
    }

    private static function iso(int $timestamp): string
    {
        return (new \DateTimeImmutable('@'.$timestamp))->setTimezone(new \DateTimeZone('Europe/Moscow'))->format(DATE_ATOM);
    }

    private static function meta(string $key, string $value): string
    {
        $escaped = str_replace(['[', ']', chr(96)], ['&#91;', '&#93;', '&#96;'],
            htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        return "\n" . '<meta property="' . $key . '" content="' . $escaped . '">';
    }

    public static function preview(?array $photo = null, string $type = 'website'): string
    {
        $photo ??= self::COVER;
        $out = self::meta('og:type', $type) . self::meta('og:image', $photo['url']);
        foreach (['type', 'width', 'height', 'alt'] as $key) {
            if (isset($photo[$key])) $out .= self::meta('og:image:'.$key, (string)$photo[$key]);
        }
        return $out;
    }

    public static function tags($article, string $description): string
    {
        $url = Canonical::newsUrl($article);
        if ($url === '') return '';
        $title = (string)$article->get('pagetitle');
        [$category, $media] = self::metadata($article);
        $section = self::CATEGORIES[$category];
        $schema = [
            '@type'=>'NewsArticle', '@id'=>$url.'#article',
            'url'=>$url, 'mainEntityOfPage'=>['@type'=>'WebPage', '@id'=>$url],
            'headline'=>$title, 'description'=>$description, 'inLanguage'=>'ru', 'articleSection'=>$section,
            'publisher'=>StructuredData::publisher(),
        ];
        $photos = [];
        foreach ($media as $entry) {
            if (($entry['kind'] ?? '') !== 'photo') continue;
            $image = self::photo((string)($entry['url'] ?? ''), $title);
            if ($image) $photos[$image['url']] = $image;
        }
        if ($photos) $schema['image'] = array_keys($photos);
        $openGraph = self::preview($photos ? reset($photos) : null, 'article') . self::meta('article:section', $section);
        $published = self::time($article->get('publishedon'));
        $edited = self::time($article->get('editedon'));
        if ($published > 0) {
            $schema['datePublished'] = self::iso($published);
            $openGraph .= self::meta('article:published_time', $schema['datePublished']);
            if ($edited > $published) {
                $schema['dateModified'] = self::iso($edited);
                $openGraph .= self::meta('article:modified_time', $schema['dateModified']);
            }
        }
        return $openGraph . StructuredData::script($schema);
    }
}
