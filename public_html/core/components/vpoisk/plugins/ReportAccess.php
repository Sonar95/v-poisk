<?php
use Vpoisk\ReportVisibility as Visibility;
if (!isset($modx) || $modx->context->get('key') !== 'web') return;
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';

// A lightweight retry and reconciliation check, separate from the access decision.
if ($modx->event->name === 'OnHandleRequest') {
    try {
        require_once MODX_CORE_PATH . 'components/vpoisk/src/IndexNow.php';
        \Vpoisk\IndexNow::schedule($modx, false);
    } catch (\Throwable $error) {
        error_log('[IndexNow] Scheduling unavailable');
    }
}

try {
    switch ($modx->event->name) {
        case 'OnHandleRequest':
            // MODX may redirect an explicit resource ID to a name-bearing URI.
            if (!isset($_GET['id']) || !is_scalar($_GET['id']) || isset($_GET['q'])) return;
            $row = Visibility::lookup($modx, (int)$_GET['id']);
            if ($row && !Visibility::visible($row)) Visibility::deny();
            break;
        case 'OnPageNotFound':
            // MODX otherwise forwards unpublished resources to the home page.
            $path = ltrim((string)($modx->resourceIdentifier ?? ''), '/');
            if (strpos($path, 'spisok-propavshix/') === 0
                || (ctype_digit($path) && Visibility::lookup($modx, (int)$path))) {
                Visibility::deny();
            }
            break;
        case 'OnLoadWebDocument':
            $doc = $modx->resource;
            if (!$doc || (int)$doc->get('template') !== Visibility::TEMPLATE) return;
            if (!Visibility::visible(Visibility::lookup($modx, (int)$doc->get('id')))) Visibility::deny();
            header('Cache-Control: private, no-store, max-age=0');
            break;
    }
} catch (\Throwable $error) {
    $modx->log(1, '[ReportAccess] Cannot verify public status');
    Visibility::deny(503);
}
