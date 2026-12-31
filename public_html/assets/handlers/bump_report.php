<?php
// Файл /assets/handlers/bump_report.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');

header('Content-Type: application/json');

// Проверяем авторизацию
if (!$modx->user || !$modx->user->isAuthenticated()) {
    echo json_encode(array('success' => false, 'message' => 'Не авторизован'));
    exit;
}

// Получаем ID заявки
$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if (!$id) {
    echo json_encode(array('success' => false, 'message' => 'Неверный ID заявки'));
    exit;
}

$resource = $modx->getObject('modResource', $id);
if (!$resource) {
    echo json_encode(array('success' => false, 'message' => 'Заявка не найдена'));
    exit;
}

// Проверяем права
$isAdmin = $modx->user->isMember('Administrator');
$isAuthor = ($resource->get('createdby') == $modx->user->get('id'));

if (!$isAdmin && !$isAuthor) {
    echo json_encode(array('success' => false, 'message' => 'Доступ запрещен'));
    exit;
}

// Проверяем статус (только "В поиске" или "Модерация")
$tvStatus = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
$status = 'moderation';
if ($tvStatus) {
    $statusValue = $tvStatus->getValue($id);
    if (!empty($statusValue)) {
        $status = $statusValue;
    }
}

if ($status != 'searching' && $status != 'moderation' && $status != 'rejected') {
    echo json_encode(array(
        'success' => false, 
        'message' => 'Поднять можно только активные заявки (В поиске или На модерации)'
    ));
    exit;
}

// Проверяем время последнего поднятия
$publishedon = $resource->get('publishedon');
if (empty($publishedon) || $publishedon == '0000-00-00 00:00:00') {
    $publishedon = $resource->get('createdon');
}

$now = time();
$publishedTimestamp = strtotime($publishedon);
$hoursPassed = ($now - $publishedTimestamp) / 3600;

// Для администраторов - без ограничений
if (!$isAdmin && $hoursPassed < 72) {
    $hoursLeft = ceil(72 - $hoursPassed);
    $daysLeft = floor($hoursLeft / 24);
    $hoursLeftRemain = $hoursLeft % 24;
    $timeLeftText = '';
    if ($daysLeft > 0) {
        $timeLeftText .= $daysLeft . ' д. ';
    }
    $timeLeftText .= $hoursLeftRemain . ' ч.';
    
    echo json_encode(array(
        'success' => false, 
        'message' => 'Поднятие доступно через ' . $timeLeftText
    ));
    exit;
}

// Обновляем publishedon
$resource->set('publishedon', date('Y-m-d H:i:s'));

// Также обновляем editedon для отслеживания
$resource->set('editedon', date('Y-m-d H:i:s'));

if ($resource->save()) {
    $resource->clearCache((string)$resource->get('context_key') ?: 'web');
    
    echo json_encode(array(
        'success' => true, 
        'message' => 'Заявка успешно поднята!'
    ));
} else {
    echo json_encode(array(
        'success' => false, 
        'message' => 'Ошибка при поднятии заявки'
    ));
}
exit;
?>
