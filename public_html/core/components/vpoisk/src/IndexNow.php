<?php
namespace Vpoisk;

require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';
require_once __DIR__ . '/IndexNowQueue.php';

final class IndexNow
{
    private static bool $scheduled = false;

    public static function directory(): string
    {
        // Persistent and outside public_html. Never put the queue in the MODX cache.
        return dirname(rtrim(MODX_BASE_PATH, '/')) . '/.vpoisk-indexnow';
    }

    public static function schedule($modx, bool $changed = true): void
    {
        if (PHP_SAPI === 'cli') return;
        $dir = self::directory();
        if (!@is_file("$dir/enabled")) return;
        if ($changed) @touch("$dir/dirty");
        if (self::$scheduled || (!$changed && !@is_file("$dir/dirty") && @filemtime("$dir/scan") > time() - 60)) return;
        self::$scheduled = true;
        register_shutdown_function(static function () use ($modx, $dir) {
            try {
                ignore_user_abort(true);
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                self::run($modx, $dir);
                // A second editor may have committed while the first POST was in flight.
                clearstatcache(true, "$dir/dirty");
                if (is_file("$dir/dirty")) self::run($modx, $dir);
            } catch (\Throwable $e) {
                // Never expose page addresses, personal information or the key in error logs.
                error_log('[IndexNow] Background check failed. Retry on the next scan.');
            }
        });
    }

    private static function path(string $uri, string $prefix): ?string
    {
        $uri = ltrim(trim($uri), '/');
        if (!str_starts_with($uri, $prefix) || strlen($uri) <= strlen($prefix) || strpbrk($uri, '?#') !== false) {
            return null;
        }
        $parts = explode('/', $uri);
        foreach ($parts as &$part) {
            $part = rawurldecode($part);
            if ($part === '.' || $part === '..' || preg_match('~[/\\\\\x00-\x1F\x7F]~', $part)) {
                return null;
            }
            $part = str_replace('~', '%7E', rawurlencode($part));
        }
        unset($part);
        $path = '/' . implode('/', $parts);
        return strlen($path) <= 2028 ? $path : null;
    }

    /** A single DB read sees the final approval state together with the public content. */
    public static function snapshot($modx): array
    {
        $r = $modx->getTableName('modResource');
        $t = $modx->getTableName('modTemplateVar');
        $v = $modx->getTableName('modTemplateVarResource');
        $status = $modx->query("SELECT id FROM $t WHERE name='search_status'");
        if (!$status || !($statusId = (int)$status->fetchColumn())) throw new \RuntimeException('Missing status TV');

        // Ignore engagement counters, internal moderation notes and report bumps.
        // Only paths and fingerprints are kept. Never send column or TV values to IndexNow.
        $rows = $modx->query("SELECT r.id, r.template, r.uri, s.value AS status,
            SHA2(CONCAT_WS(CHAR(0),r.id,r.parent,r.pagetitle,r.content,
                IF(r.template=6,CONCAT_WS(CHAR(0),r.properties,r.publishedon),'')),256) AS body_hash,
            t.name AS tv, SHA2(v.value,256) AS value_hash
            FROM $r r
            LEFT JOIN $v s ON s.contentid=r.id AND s.tmplvarid=$statusId
            LEFT JOIN ($v v INNER JOIN $t t ON t.id=v.tmplvarid
                AND t.name NOT IN ('news_likes','news_views','deny_reason','post_limit')) ON v.contentid=r.id
            WHERE r.context_key='web' AND r.published=1 AND r.deleted=0
              AND ((r.template=2 AND s.value IN ('searching','found'))
                OR (((r.id=342 AND r.template=5) OR (r.parent=342 AND r.template=6))
                    AND r.pub_date<=UNIX_TIMESTAMP() AND (r.unpub_date=0 OR r.unpub_date>UNIX_TIMESTAMP())))
            ORDER BY r.template,r.id,v.tmplvarid");
        if (!$rows) throw new \RuntimeException('Cannot read current publications');
        $feed = false;
        $hashes = [];
        while ($row = $rows->fetch(\PDO::FETCH_ASSOC)) {
            $template = (int)$row['template'];
            if ($template === 5) {
                $feed = trim($row['uri'], '/') === 'novosti';
                continue;
            }
            if ($template === 6 && !$feed) continue;
            if ($template === 2 && !ReportVisibility::isPublic($row['status'], true, false)) continue;
            $path = self::path((string)$row['uri'], $template === 2 ? 'spisok-propavshix/' : 'novosti/');
            if ($path === null) continue;
            if (!isset($hashes[$path])) {
                $hashes[$path] = hash_init('sha256');
                hash_update($hashes[$path], $row['body_hash']);
            }
            if ($row['tv'] !== null) hash_update($hashes[$path], $row['tv'] . ':' . $row['value_hash']);
        }
        if ($rows->errorCode() !== '00000') throw new \RuntimeException('Incomplete scan');
        return array_map('hash_final', $hashes);
    }

    public static function save(string $dir, array $state): void
    {
        $raw = json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $tmp = "$dir/state.tmp";
        if (file_put_contents($tmp, $raw) !== strlen($raw) || !rename($tmp, "$dir/state.json")) {
            throw new \RuntimeException('Cannot persist queue');
        }
    }

    public static function run($modx, string $dir, ?callable $transport = null): void
    {
        $lock = fopen("$dir/lock", 'c');
        if (!$lock) throw new \RuntimeException('Lock unavailable');
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return; }
        try {
            clearstatcache();
            if (!is_file("$dir/enabled")) return;
            if (is_file("$dir/dirty")) unlink("$dir/dirty");
            touch("$dir/scan");
            $state = json_decode(file_get_contents("$dir/state.json"), true, 512, JSON_THROW_ON_ERROR);
            if (empty($state['version']) || $state['version'] !== 1) throw new \RuntimeException('Missing baseline');
            $now = time();
            IndexNowQueue::update($state, self::snapshot($modx), $now);
            self::save($dir, $state); // A timeout or interruption must not discard changes.
            $batch = IndexNowQueue::batch($state, $now);
            if (!$batch) return;
            $send = $transport ?? [IndexNowQueue::class, 'send'];
            $code = $send($batch, trim(file_get_contents("$dir/key")));
            IndexNowQueue::result($state, $batch, $code, time());
            self::save($dir, $state);
            if ($code !== 200) error_log('[IndexNow] HTTP ' . $code . ', queued for retry: ' . count($batch));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
