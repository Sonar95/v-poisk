<?php
namespace Vpoisk;

/** Public news metadata. Keeps the visible headline and article unchanged. */
final class NewsSeo
{
    private const TITLE_LIMIT = 70;
    private const DESCRIPTION_LIMIT = 170;

    public static function catalog(string $category, bool $saved): array
    {
        if ($saved) {
            return ['Сохранённые новости', 'Статьи, события и сводки, которые вы сохранили для чтения в этом браузере.'];
        }
        return match ($category) {
            'project' => ['Новости проекта по поиску пропавших людей', 'Обновления портала, новые возможности поиска и сообщения команды для родственников пропавших и волонтёров.'],
            'reports' => ['Сводки о поиске пропавших людей', 'Последние сведения о поисках, результатах работы волонтёров и завершённых поисковых операциях.'],
            'events' => ['События и новости для семей пропавших людей', 'Важные события и сообщения, которые могут помочь семьям пропавших людей и участникам поисков.'],
            'useful' => ['Полезные материалы о поиске пропавших людей', 'Рекомендации для родственников и волонтёров о том, как начать поиск, составить ориентировку и передать сведения.'],
            default => ['Новости и сводки о поиске пропавших людей', 'Читайте новости проекта и сводки о поисках пропавших людей. В ленте также собраны рекомендации для родственников и волонтёров.'],
        };
    }

    private static function clean(string $text): string
    {
        // Remove flags, decorative pictograms and their modifiers, but keep №, dates and numbers.
        $text = preg_replace('~[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}\x{20E3}\x{203C}\x{2049}]+~u', ' ', $text);
        $text = preg_replace('~[«"“]?\bV[\h\p{Pd}]*POISK\b[»"”]?~iu', '', $text);
        $text = preg_replace('~^[\h|:–—]+|[\h|:–—-]+$~u', '', $text);
        return trim(preg_replace('~\s+~u', ' ', $text));
    }

    private static function headline(string $title): string
    {
        // Keep an indivisible headline intact. Only omit an explanatory tail.
        if (mb_strlen($title) > self::TITLE_LIMIT &&
            preg_match('~^(.+?)(?:\s+[—–-]|:)\s+(?:как|где|когда|зачем|что нужно|подробности|инструкция|памятка)\b~iu', $title, $m)
            && mb_strlen($m[1]) >= 30 && mb_strlen($m[1]) <= self::TITLE_LIMIT) {
            return $m[1];
        }
        return $title;
    }

    private static function shorten(string $sentence): string
    {
        $part = mb_substr($sentence, 0, self::DESCRIPTION_LIMIT - 1);
        if (preg_match('~^(.{60,})(?:\s+[—–]\s+|;\s+)~u', $part, $m)) {
            return rtrim($m[1], ' .') . '.';
        }
        // With no sentence or clause boundary, mark the excerpt explicitly.
        $words = preg_replace('~\s+\S*$~u', '', mb_substr($sentence, 0, self::DESCRIPTION_LIMIT));
        if (mb_strlen($words) > mb_strlen($part)) $words = $part;
        return rtrim($words, " ,;:-.") . '…';
    }

    private static function description(string $html, string $headline, string $title): string
    {
        $html = preg_replace('~<br\b[^>]*>~i', ' ', $html);
        $html = preg_replace('~</(?:p|div|li|h[1-6])>\s*~i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~:\h*\R+\h*~u', ': ', $text);
        $parts = preg_split('~\R+|(?<!\b\p{L}\.)(?<!\bул\.)(?<!\bим\.)(?<=[.!?…])\h+(?=[«"“\p{Lu}\d])~u', $text);
        $description = '';
        foreach ($parts as $part) {
            $part = self::clean($part);
            if ($part === '' || rtrim($part, '.') === rtrim($headline, '.') || rtrim($part, '.') === rtrim($title, '.')) {
                continue;
            }
            if (preg_match('~[\p{L}\d]$~u', $part)) $part .= '.';
            if ($description === '') {
                if (mb_strlen($part) > self::DESCRIPTION_LIMIT) return self::shorten($part);
                $description = $part;
                continue;
            }
            if (mb_strlen($description . ' ' . $part) <= self::DESCRIPTION_LIMIT) $description .= ' ' . $part;
            break;
        }
        return $description !== '' ? $description : $headline;
    }

    public static function compose(string $title, string $html): array
    {
        $headline = self::clean($title);
        $title = self::headline($headline);
        $description = self::description($html, $headline, $title);
        return [$title !== '' ? $title : 'Новость', $description !== '' ? $description : 'Материал из ленты новостей.'];
    }

    public static function tags(string $title, string $html): string
    {
        return self::render(...self::compose($title, $html));
    }

    public static function render(string $title, string $description): string
    {
        [$title, $description] = array_map(static function (string $text): string {
            return str_replace(['[', ']', chr(96)], ['&#91;', '&#93;', '&#96;'],
                htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }, [$title, $description]);
        return '<title>' . $title . "</title>\n"
            . '<meta name="description" content="' . $description . '">' . "\n"
            . '<meta property="og:title" content="' . $title . '">' . "\n"
            . '<meta property="og:description" content="' . $description . '">';
    }
}
