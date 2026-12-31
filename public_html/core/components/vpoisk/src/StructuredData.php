<?php
namespace Vpoisk;

/** Schema.org data for the public website and the publisher of its news. */
final class StructuredData
{
    // In the main navigation, resource 1 is "Главная". The domain root is the feed.
    private const HOME = ['Главная', Canonical::BASE . 'glavnaya'];
    private const NEWS = ['Новости', Canonical::BASE . 'novosti/'];

    public static function script(array $schema): string
    {
        // Encode user text for both the HTML script context and subsequent MODX parser passes.
        $json = json_encode(['@context'=>'https://schema.org'] + $schema,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP |
            JSON_HEX_QUOT | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $json = str_replace(['[[', ']]', chr(96)], ['\u005b\u005b', '\u005d\u005d', '\u0060'], $json);
        return "\n" . '<script type="application/ld+json">' . $json . '</script>';
    }

    public static function publisher(): array
    {
        return [
            '@type'=>'Organization', '@id'=>Canonical::BASE . '#organization',
            'name'=>'V-POISK', 'url'=>Canonical::BASE,
            'logo'=>Canonical::BASE . 'assets/images/logo.png',
        ];
    }

    public static function organization(): string
    {
        return self::script(self::publisher() + [
            'description'=>'Поисково-информационный портал для поиска пропавших людей, публикации ориентировок и координации помощи.',
            'email'=>'support@v-poisk.ru',
            'sameAs'=>['https://vk.ru/vpoisk_ru', 'https://max.ru/channel_vpoisk', 'https://ok.ru/group/70000059874480'],
        ]);
    }

    private static function trail(array $steps): string
    {
        $items = [];
        foreach ($steps as [$label, $url]) {
            if (trim($label) === '' || !str_starts_with($url, Canonical::BASE)) return '';
            $items[] = [
                '@type'=>'ListItem', 'position'=>count($items) + 1,
                'name'=>$label, 'item'=>$url, 'url'=>$url,
            ];
        }
        return self::script(['@type'=>'BreadcrumbList', 'itemListElement'=>$items]);
    }

    public static function feedback(string $url): string
    {
        return self::trail([self::HOME, ['Обратная связь', $url]]);
    }

    public static function report(string $url, string $heading): string
    {
        return self::trail([self::HOME, ['Лента', Canonical::BASE], [$heading, $url]]);
    }

    public static function article(string $url, string $heading): string
    {
        return self::trail([self::HOME, self::NEWS, [$heading, $url]]);
    }

    public static function newsFeed(string $url, string $category): string
    {
        if ($category === '') return self::trail([self::HOME, ['Новости', $url]]);
        require_once __DIR__ . '/NewsArticle.php';
        $name = NewsArticle::CATEGORIES[$category] ?? '';
        return self::trail([self::HOME, self::NEWS, [$name, $url]]);
    }
}
