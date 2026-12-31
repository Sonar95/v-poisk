<?php
use Vpoisk\ReportVisibility;
use Vpoisk\ReportSeo;

if (!isset($modx) || !$modx->resource) return '';
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';
if ((int)$modx->resource->get('template') !== ReportVisibility::TEMPLATE) return '';
try {
    require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportSeo.php';
    $data = ReportSeo::load($modx, (int)$modx->resource->get('id'));
    if ($data === null) ReportVisibility::deny();
    $modx->setPlaceholder('vpoisk.reportHeading', (string)$data['full_name']);
    return ReportSeo::tags($data);
} catch (Throwable $error) {
    $modx->log(1, '[ReportMeta] Cannot build report metadata');
    ReportVisibility::deny(503);
}
