<?php
namespace Vpoisk;

final class NewsUrl
{
    private const MAX_WORDS = 4;
    private const MAX_LENGTH = 28;
    private const LATIN = [
        'а'=>'a', 'б'=>'b', 'в'=>'v', 'г'=>'g', 'д'=>'d', 'е'=>'e', 'ё'=>'yo', 'ж'=>'zh',
        'з'=>'z', 'и'=>'i', 'й'=>'y', 'к'=>'k', 'л'=>'l', 'м'=>'m', 'н'=>'n', 'о'=>'o',
        'п'=>'p', 'р'=>'r', 'с'=>'s', 'т'=>'t', 'у'=>'u', 'ф'=>'f', 'х'=>'kh', 'ц'=>'ts',
        'ч'=>'ch', 'ш'=>'sh', 'щ'=>'shch', 'ъ'=>'', 'ы'=>'y', 'ь'=>'', 'э'=>'e', 'ю'=>'yu',
        'я'=>'ya', 'і'=>'i', 'ї'=>'yi', 'є'=>'ye', 'ґ'=>'g', 'ў'=>'u',
    ];
    private const SKIP = [
        'и','а','но','или','в','во','на','по','у','о','об','обо','от','за','из','для','к','ко',
        'с','со','до','под','над','при','через','что','как','это','еще','ещё','также','уже',
        'the','an','a','and','of','to','for','in','on','at','with',
    ];

    public static function alias(string $title, int $id): string
    {
        if ($id < 1) throw new \InvalidArgumentException('Missing news ID');
        $title = mb_strtolower(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8');
        preg_match_all('~[a-z0-9а-яёіїєґў]+~u', $title, $matches);
        $words = [];
        foreach ($matches[0] as $word) {
            if (in_array($word, self::SKIP, true)) continue;
            $token = strtr($word, self::LATIN);
            if ($token === '') continue;
            if (strlen(implode('-', [...$words, $token])) > self::MAX_LENGTH) {
                if ($words) break;
                continue;
            }
            $words[] = $token;
            if (count($words) === self::MAX_WORDS) break;
        }
        if (in_array(end($words), ['ne', 'not'], true)) array_pop($words);
        return ($words ? implode('-', $words) : 'novost') . '-' . $id;
    }

    /** Get the database ID before publishing. No provisional path is ever committed. */
    public static function save($modx, $article): bool
    {
        if (!$article->isNew()) return $article->save();
        if (!$modx->beginTransaction()) return false;
        try {
            $article->set('published', 0);
            $article->set('alias', 'draft-' . bin2hex(random_bytes(12)));
            if (!$article->save()) throw new \RuntimeException('Cannot reserve news ID');
            $id = (int)$article->get('id');
            $alias = self::alias((string)$article->get('pagetitle'), $id);
            $article->set('alias', $alias);
            $path = $article->getAliasPath($alias);
            if ($path !== 'novosti/' . $alias ||
                $modx->getCount('modResource', ['context_key'=>'web', 'uri'=>$path, 'id:!='=>$id])) {
                throw new \RuntimeException('Unexpected news URL');
            }
            $article->set('published', 1);
            if (!$article->save() || $article->get('uri') !== $path || !$modx->commit()) {
                throw new \RuntimeException('Cannot publish news');
            }
            return true;
        } catch (\Throwable $error) {
            $modx->rollBack();
            $modx->log(1, '[NewsUrl] News publication rolled back');
            return false;
        }
    }
}
