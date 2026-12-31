<?php
require dirname(__DIR__, 2) . '/config.core.php';
require __DIR__ . '/snippet/WebpImages.php';

header('X-Content-Type-Options: nosniff');
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$input = $_GET['src'] ?? null;
$path = is_string($input) && strlen($input) <= 1024 ? vpoiskWebpPath($input) : null;
if (!$path || !vpoiskWebpSource($path)) {
    http_response_code(404);
    exit;
}

// Preserve old URLs in previously rendered pages.
$original = '/' . implode('/', array_map('rawurlencode', explode('/', $path)));
header('Cache-Control: no-store');
header('Location: ' . vpoiskWebpUrl($original), true, 302);
