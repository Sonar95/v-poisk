<?php
namespace Vpoisk;

final class ReportVisibility
{
    const TEMPLATE = 2;
    const PUBLIC_STATUSES = ['searching', 'found'];

    public static function isPublic($status, $published, $deleted): bool
    {
        return (bool)$published && !$deleted && in_array($status, self::PUBLIC_STATUSES, true);
    }

    public static function isReport($resource): bool
    {
        return $resource && (int)$resource->get('template') === self::TEMPLATE
            && $resource->get('context_key') === 'web' && !$resource->get('deleted');
    }

    // Never trust cached page fields or the TV default for public access.
    private static function selectSql($modx): string
    {
        $r = $modx->getTableName('modResource');
        $t = $modx->getTableName('modTemplateVar');
        $v = $modx->getTableName('modTemplateVarResource');
        return "SELECT r.id, r.uri, r.createdby, r.published, r.deleted, v.value AS status
            FROM $r r LEFT JOIN $v v ON v.contentid = r.id
            AND v.tmplvarid = (SELECT id FROM $t WHERE name = 'search_status')
            WHERE r.context_key = 'web' AND r.template = " . self::TEMPLATE;
    }

    public static function lookup($modx, int $id, bool $lock = false)
    {
        $sql = self::selectSql($modx) . ' AND r.id = ' . $id . ($lock ? ' FOR UPDATE' : '');
        $result = $modx->query($sql);
        if (!$result) throw new \RuntimeException('Report read failed');
        return $result->fetch(\PDO::FETCH_ASSOC);
    }

    public static function visible($row): bool
    {
        return $row && self::isPublic($row['status'], $row['published'], $row['deleted']);
    }

    public static function publicUris($modx): \Generator
    {
        $result = $modx->query(self::selectSql($modx) . ' AND r.published=1 AND r.deleted=0 ORDER BY r.id');
        if (!$result) throw new \RuntimeException('Sitemap read failed');
        while ($row = $result->fetch(\PDO::FETCH_ASSOC)) {
            $uri = ltrim(trim($row['uri']), '/');
            if (self::visible($row) && $uri !== '') yield (int)$row['id'] => $uri;
        }
    }

    public static function deny(int $code = 404): void
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex');
        $title = $code === 404 ? 'Страница не найдена' : 'Страница временно недоступна';
        echo '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
            . '<meta name="robots" content="noindex"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $title . '</title></head><body style="font:16px system-ui;color:#164575;text-align:center;padding:10vh 1rem">'
            . '<main><h1>' . $title . '</h1><a href="/">Перейти в ленту</a></main></body></html>';
        exit;
    }

    public static function afterChange($modx, $report, bool $routesChanged = false): void
    {
        $report->clearCache('web');
        // Feed, slider and sitemap run uncached. Only regenerate routing when URLs
        // or publication flags change. Never flush other contexts or all caches.
        if ($routesChanged) {
            $modx->cacheManager->refresh(['context_settings' => ['contexts' => ['web']]]);
        }
        try {
            require_once MODX_CORE_PATH . 'components/vpoisk/src/IndexNow.php';
            \Vpoisk\IndexNow::schedule($modx);
        } catch (\Throwable $error) {
            error_log('[IndexNow] Scheduling unavailable');
        }
    }
}
