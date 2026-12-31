<?php
if (!isset($modx) || !$modx->resource) return '';
require_once MODX_CORE_PATH . 'components/vpoisk/src/Canonical.php';

try {
    return \Vpoisk\Canonical::resource($modx);
} catch (Throwable $error) {
    $modx->log(1, '[Canonical] Unable to resolve public resource');
    return '';
}
