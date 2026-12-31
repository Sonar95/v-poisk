<?php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function tickerResponse($success, $message, $data = array(), $status = 200) {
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
    tickerResponse(false, 'Доступ только для администраторов', array(), 403);
}

$defaultText = '⚠️ ВАЖНАЯ ИНФОРМАЦИЯ: Если вы видели человека с ориентировки, немедленно сообщите 112 · 📢 Новые методы поиска | Волонтеры требуются в каждый регион · 🆘 Будьте внимательны, каждая минута на счету';
$currentText = (string)$modx->getOption('ticker_text', null, $defaultText);
$currentSpeed = (int)$modx->getOption('ticker_speed', null, 42);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    tickerResponse(true, '', array(
        'text' => $currentText,
        'speed' => $currentSpeed,
    ));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tickerResponse(false, 'Метод запроса не поддерживается', array(), 405);
}

if (
    !isset($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest'
) {
    tickerResponse(false, 'Некорректный запрос', array(), 400);
}

$text = isset($_POST['ticker_text']) ? trim((string)$_POST['ticker_text']) : '';
$speed = isset($_POST['ticker_speed']) ? (int)$_POST['ticker_speed'] : 42;
$textLength = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);

if ($text === '' || $textLength > 600) {
    tickerResponse(false, 'Введите текст длиной от 1 до 600 символов', array(), 422);
}
if ($speed < 10 || $speed > 120) {
    tickerResponse(false, 'Скорость должна быть от 10 до 120 секунд', array(), 422);
}

$values = array(
    'ticker_text' => $text,
    'ticker_speed' => (string)$speed,
);

foreach ($values as $key => $value) {
    $setting = $modx->getObject('modSystemSetting', array('key' => $key));
    if (!$setting) {
        $setting = $modx->newObject('modSystemSetting');
        $setting->set('key', $key);
        $setting->set('xtype', $key === 'ticker_speed' ? 'numberfield' : 'textfield');
        $setting->set('namespace', 'core');
        $setting->set('area', 'site');
    }
    $setting->set('value', $value);
    if (!$setting->save()) {
        tickerResponse(false, 'Не удалось сохранить настройки', array(), 500);
    }
}

$modx->setOption('ticker_text', $text);
$modx->setOption('ticker_speed', $speed);
$modx->cacheManager->refresh();

tickerResponse(true, 'Бегущая строка сохранена. Кэш сайта очищен.', array(
    'text' => $text,
    'speed' => $speed,
));
