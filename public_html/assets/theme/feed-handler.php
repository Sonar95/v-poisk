<?php
// The same query and card template serve the initial page and pagination.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false]);
    exit;
}
if (($_POST['action'] ?? '') !== 'get_feed'
    || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'xmlhttprequest') {
    http_response_code(400);
    echo json_encode(['success' => false]);
    exit;
}

require dirname(__DIR__, 2) . '/config.core.php';
require MODX_CORE_PATH . 'model/modx/modx.class.php';
$modx = new modX();
$modx->initialize('web');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$scriptProperties = ['mode' => 'json'];
echo include MODX_ASSETS_PATH . 'theme/snippet/FeedResources.php';