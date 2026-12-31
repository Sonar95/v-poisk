<?php
namespace Vpoisk;

require_once __DIR__ . '/ReportVisibility.php';

/** Builds the four head tags for template 2. Never persists personal data in metadata fields. */
final class ReportSeo
{
    private const BRAND = ' | V-POISK';
    private const CATEGORIES = [5 => 'svo', 6 => 'children', 25 => 'civilian'];

    public static function load($modx, int $id): ?array
    {
        $r = $modx->getTableName('modResource');
        $t = $modx->getTableName('modTemplateVar');
        $v = $modx->getTableName('modTemplateVarResource');
        // Read only the fields used below. Free text and photo paths are presence flags.
        $sql = "SELECT r.pagetitle, r.parent, p.parent AS grandparent, r.published, r.deleted, t.name,
            CASE WHEN t.name IN ('photo','features','special_features','description_full')
                 THEN IF(TRIM(v.value) <> '', '1', '') ELSE v.value END AS val
            FROM $r r LEFT JOIN $r p ON p.id=r.parent
            JOIN $v v ON v.contentid=r.id JOIN $t t ON t.id=v.tmplvarid
            WHERE r.id=$id AND r.context_key='web' AND r.template=" . ReportVisibility::TEMPLATE . "
            AND t.name IN ('search_status','full_name','call_sign','direction','city','missing_date',
              'missing_since_date','last_contact_date','features','special_features','photo','description_full')";
        $st = $modx->query($sql);
        if (!$st) throw new \RuntimeException('Report metadata read failed');
        $data = ['id' => $id];
        while ($row = $st->fetch(\PDO::FETCH_ASSOC)) {
            $data[$row['name']] = $row['val'];
            $base = $row;
        }
        if (!isset($base) || !ReportVisibility::isPublic($data['search_status'] ?? null, $base['published'], $base['deleted'])) {
            return null;
        }
        $data['category'] = self::CATEGORIES[$base['parent']] ?? self::CATEGORIES[$base['grandparent']] ?? 'other';
        $data['full_name'] = trim($data['full_name'] ?? '') ?: $base['pagetitle'];
        if ($data['category'] === 'svo' && !empty($data['direction'])) {
            require_once MODX_ASSETS_PATH . 'theme/snippet/MissingDirections.php';
            if (!in_array(trim($data['direction']), getMissingDirections($modx), true)) unset($data['direction']);
        }
        // Only another public report can trigger disambiguation. Never expose a private match.
        $match = $modx->prepare("SELECT s.value AS status,r.published,r.deleted FROM $r r
            LEFT JOIN $v f ON f.contentid=r.id AND f.tmplvarid=(SELECT id FROM $t WHERE name='full_name')
            JOIN $v s ON s.contentid=r.id AND s.tmplvarid=(SELECT id FROM $t WHERE name='search_status')
            WHERE r.id<>$id AND r.context_key='web' AND r.template=" . ReportVisibility::TEMPLATE . "
            AND r.published=1 AND r.deleted=0 AND COALESCE(NULLIF(TRIM(f.value),''),TRIM(r.pagetitle))=?");
        if (!$match || !$match->execute([$data['full_name']])) throw new \RuntimeException('Name check failed');
        while ($row = $match->fetch(\PDO::FETCH_ASSOC)) {
            if (ReportVisibility::visible($row)) {
                $data['duplicate'] = true;
                break;
            }
        }
        return $data;
    }

    private static function clean(string $value): string
    {
        $text = strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return trim((string)preg_replace('/[\s\p{C}]+/u', ' ', $text));
    }

    private static function optional(string $value, bool $callSign = false): string
    {
        $s = trim(self::clean($value), " \t\n\r\0\x0B\"'");
        $s = preg_replace('/^[«“„]+|[»”]+$/u', '', $s);
        if (!$s || preg_match('/неизвест|не указан|нет данных|другой регион|не знаю|^нет$|не помню|уточня|не установ|^н[\/.]д/iu', $s)) return '';
        if ($callSign) {
            return preg_match("~^[\p{L}][\p{L}0-9 ’'-]{0,23}$~uD", $s) && !preg_match('/\d{4}/u', $s) ? $s : '';
        }
        // City/region only. Never interpolate addresses, coordinates or arbitrary field text.
        if (preg_match('/(?:^|[\s,])(?:ул|улица|проспект|пер|переулок|д|дом|кв|корп|шоссе|мкр|район|квартал|набережная|проезд)(?:[.,\s]|$)/iu', $s)) return '';
        return preg_match("~^[\p{L}][\p{L} .,()’'-]{1,52}$~uD", $s) ? rtrim($s, ' .,') : '';
    }

    private static function dateValue(string $raw): string
    {
        if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)(?:[ T]\d\d:\d\d:\d\d)?$/D', trim($raw), $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return '';
        return $m[3] . '.' . $m[2] . '.' . $m[1];
    }

    private static function title(string $name, string $number, array $phrases): string
    {
        foreach ($phrases as $phrase) {
            $title = $name . ' — ' . $phrase . $number . self::BRAND;
            if (mb_strlen($title, 'UTF-8') <= 70) return $title;
        }
        return $title; // Never truncate a name to fit a soft limit.
    }

    public static function compose(array $d): array
    {
        if (!in_array($d['search_status'] ?? null, ReportVisibility::PUBLIC_STATUSES, true)) {
            throw new \DomainException('Private report');
        }
        $id = (int)$d['id'];
        $name = self::clean($d['full_name'] ?? '');
        $number = $name !== '' && !empty($d['duplicate']) ? ' № ' . $id : '';
        if ($name === '') $name = 'Ориентировка № ' . $id;
        $ref = $number ? ' Ориентировка' . $number . '.' : '';
        if ($d['search_status'] === 'found') {
            return [
                self::title($name, $number, ['человек найден, поиск завершён', 'поиск завершён']),
                $name . '. Человек найден. Поиск завершён.' . $ref . ' Благодарим всех, кто помогал в поиске и распространении ориентировки.',
            ];
        }
        $category = $d['category'];
        $svo = $category === 'svo';
        $city = in_array($category, ['children','civilian'], true) ? self::optional($d['city'] ?? '') : '';
        $place = $city ? ', ' . $city : '';
        if ($svo) {
            $phrases = ['поиск пропавшего человека на СВО', 'поиск человека на СВО'];
        } elseif ($category === 'children') {
            $phrases = ['поиск ребёнка' . $place, 'поиск ребёнка'];
        } else {
            $phrases = ['поиск пропавшего человека' . $place, 'поиск человека' . $place, 'поиск человека'];
        }
        $title = self::title($name, $number, $phrases);
        $missing = self::dateValue($svo ? ($d['missing_since_date'] ?? '') : ($d['missing_date'] ?? ''));
        $last = $svo ? self::dateValue($d['last_contact_date'] ?? '') : '';
        $region = $svo ? self::optional($d['direction'] ?? '') : '';
        $sign = $svo ? self::optional($d['call_sign'] ?? '', true) : '';
        $intro = $category === 'children' ? 'Разыскивается ребёнок — ' : 'Разыскивается ';
        $description = $intro . $name . ($sign ? ', позывной «' . $sign . '»' : '') . '.' . $ref;
        $parts = [];
        if ($city) $parts[] = 'Место пропажи — ' . $city . '.';
        if ($missing) $parts[] = 'Дата пропажи — ' . $missing . '.';
        if (!$missing && $last) $parts[] = 'Последняя связь — ' . $last . '.';
        if ($region) $parts[] = 'Направление — ' . $region . '.';
        if ($missing && $last && strtotime($last) < strtotime($missing)) $parts[] = 'Последняя связь — ' . $last . '.';
        if (!$svo) {
            $items = [];
            if (!empty($d['photo'])) $items[] = 'фото';
            if (!empty($d['features']) || !empty($d['special_features'])) $items[] = 'приметы';
            if (!empty($d['description_full'])) $items[] = 'описание';
            if ($items) {
                $tail = array_pop($items);
                $parts[] = 'В ориентировке есть ' . ($items ? implode(', ', $items) . ' и ' : '') . $tail . '.';
            }
        }
        if (!$parts) $parts[] = $svo ? 'Поиск в зоне СВО продолжается.' : 'Поиск продолжается.';
        foreach ($parts as $sentence) {
            if (mb_strlen($description . ' ' . $sentence, 'UTF-8') <= 170) $description .= ' ' . $sentence;
        }
        foreach (['Если у вас есть сведения, сообщите их команде V-POISK.', 'Сообщите, если вам что-либо известно.', 'Поиск продолжается.'] as $cta) {
            if (mb_strlen($description . ' ' . $cta, 'UTF-8') <= 170 && ($cta !== 'Поиск продолжается.' || strpos($description,'продолжается.') === false)) {
                $description .= ' ' . $cta;
                break;
            }
        }
        return [$title, $description];
    }

    public static function tags(array $data): string
    {
        $escape = static function (string $text): string {
            return str_replace(['[',']',chr(96)], ['&#91;','&#93;','&#96;'],
                htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        };
        [$title, $description] = array_map($escape, self::compose($data));
        return '<title>' . $title . "</title>\n"
            . '<meta name="description" content="' . $description . '">' . "\n"
            . '<meta property="og:title" content="' . $title . '">' . "\n"
            . '<meta property="og:description" content="' . $description . '">';
    }
}
