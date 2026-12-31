<?php
use Vpoisk\NewsSeo;
use Vpoisk\NewsArticle;

if (!isset($modx) || !$modx->resource) return '';
require_once __DIR__ . '/../src/NewsSeo.php';
require_once __DIR__ . '/../src/Canonical.php';
require_once __DIR__ . '/../src/NewsArticle.php';

$page = $modx->resource;
$rss = '<link rel="alternate" type="application/rss+xml" title="V-POISK: Новости" href="' . \Vpoisk\Canonical::BASE . 'novosti/rss.xml">' . "\n";
switch ((int)$page->get('template')) {
    case 5:
        $category = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
        $saved = ($_GET['view'] ?? '') === 'saved';
        return $rss . NewsSeo::tags(...NewsSeo::catalog($category, $saved)) . NewsArticle::preview();
    case 6:
        [$title, $description] = NewsSeo::compose((string)$page->get('pagetitle'), (string)$page->getContent());
        $tags = $rss . NewsSeo::render($title, $description);
        try {
            return $tags . NewsArticle::tags($page, $description);
        } catch (Throwable $error) {
            $modx->log(1, '[NewsMeta] Cannot build article metadata');
            return $tags . NewsArticle::preview(null, 'article');
        }
    default:
        return '';
}
