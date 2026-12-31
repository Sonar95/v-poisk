<?php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function adminSettingsResponse($success, $message, $data = array(), $status = 200) {
    http_response_code($status);
    echo json_encode(array_merge(array(
        'success' => $success,
        'message' => $message,
    ), $data), JSON_UNESCAPED_UNICODE);
    exit;
}

if (
    !$modx->user ||
    !$modx->user->isAuthenticated($modx->context->key) ||
    !$modx->user->isMember('Administrator')
) {
    adminSettingsResponse(false, 'Доступ только для администраторов', array(), 403);
}

$reportsPerPageSetting = $modx->getObject('modSystemSetting', array('key' => 'reports_per_page'));
$reportsPerPage = $reportsPerPageSetting ? (int)$reportsPerPageSetting->get('value') : 20;
if ($reportsPerPage < 1 || $reportsPerPage > 100) $reportsPerPage = 20;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    adminSettingsResponse(true, '', array(
        'reports_per_page' => $reportsPerPage,
    ));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    adminSettingsResponse(false, 'Метод запроса не поддерживается', array(), 405);
}
if (
    !isset($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest'
) {
    adminSettingsResponse(false, 'Некорректный запрос', array(), 400);
}

$reportsPerPage = isset($_POST['reports_per_page']) ? (int)$_POST['reports_per_page'] : 20;

if ($reportsPerPage < 1 || $reportsPerPage > 100) {
    adminSettingsResponse(false, 'Количество заявок должно быть от 1 до 100', array(), 422);
}

$setting = $reportsPerPageSetting;
if (!$setting) {
    $setting = $modx->newObject('modSystemSetting');
    $setting->set('key', 'reports_per_page');
    $setting->set('xtype', 'numberfield');
    $setting->set('namespace', 'core');
    $setting->set('area', 'site');
}
$setting->set('value', (string)$reportsPerPage);
if (!$setting->save()) {
    adminSettingsResponse(false, 'Не удалось сохранить количество заявок на странице', array(), 500);
}

$modx->setOption('reports_per_page', (string)$reportsPerPage);
$modx->cacheManager->refresh();

adminSettingsResponse(true, 'Настройки сохранены. Список заявок обновлён.', array(
    'reports_per_page' => $reportsPerPage,
));
