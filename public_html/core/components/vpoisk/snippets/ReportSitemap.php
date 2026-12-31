<?php
use Vpoisk\ReportVisibility as Visibility;
if (!isset($modx)) return '';
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';

try {
    // The two permanent pages previously selected by pdoSitemap. Keep the
    // existing wrapper and its legal pages. Use stored URIs, never the alias map.
    $urls = []; // Stored URI => last modification timestamp, or 0 when unknown.
    $start = (int)$modx->getOption('site_start');
    $pages = $modx->getCollection('modResource', [
        'id:IN' => [1, $start], 'context_key' => 'web', 'published' => 1, 'deleted' => 0,
    ]);
    foreach ($pages as $page) {
        $uri = (int)$page->get('id') === $start ? '' : ltrim($page->get('uri'), '/');
        $urls[$uri] = 0;
    }
    foreach (Visibility::publicUris($modx) as $uri) $urls[$uri] = 0;

    // Same news catalog and article template as VpoiskNews. Read the whole
    // archive, independent of feed pagination, filters and the visitor's session.
    $resources = $modx->getTableName('modResource');
    $news = $modx->query("SELECT template, uri, publishedon, editedon FROM $resources
        WHERE context_key = 'web' AND published = 1 AND deleted = 0
          AND ((id = 342 AND template = 5) OR (parent = 342 AND template = 6))
          AND pub_date <= UNIX_TIMESTAMP()
          AND (unpub_date = 0 OR unpub_date > UNIX_TIMESTAMP())
        ORDER BY template, id");
    if (!$news) throw new RuntimeException('News sitemap read failed');

    // Template 5 comes first. Exclude its children if the feed is unavailable.
    $feedPrefix = '';
    while ($row = $news->fetch(PDO::FETCH_ASSOC)) {
        $uri = ltrim(trim($row['uri']), '/');
        if ($uri === '' || strpbrk($uri, '?#') !== false) continue;
        if ((int)$row['template'] === 5) {
            $feedPrefix = rtrim($uri, '/') . '/';
            $urls[$feedPrefix] = 0;
        } elseif ($feedPrefix !== '' && str_starts_with($uri, $feedPrefix) && $uri !== $feedPrefix) {
            $urls[$uri] = max((int)$row['publishedon'], (int)$row['editedon']);
        }
    }

    $output = '';
    foreach ($urls as $uri => $modified) {
        $url = htmlspecialchars('https://v-poisk.ru/' . $uri, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
        $url = str_replace(['[', ']'], ['%5B', '%5D'], $url);
        $lastmod = $modified > 0 ? '<lastmod>' . gmdate('c', $modified) . '</lastmod>' : '';
        $output .= '<url><loc>' . $url . '</loc>' . $lastmod . "</url>\n";
    }
    $xml = $modx->getChunk('VpoiskSitemapWrapper', ['output' => $output]);
    if (!$xml || strpos($xml, '<urlset') === false) throw new RuntimeException('Missing sitemap wrapper');
    header('Cache-Control: no-store');
    return $xml;
} catch (Throwable $error) {
    $modx->log(1, '[ReportSitemap] Generation failed');
    http_response_code(503);
    header('Cache-Control: no-store');
    exit;
}
