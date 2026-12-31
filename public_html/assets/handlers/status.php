<?php
// Файл /assets/handlers/status.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportStatus.php';

header('Content-Type: application/json');

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$status = isset($_POST['status']) ? $_POST['status'] : '';

// Разрешенные статусы
$allowedStatuses = array('moderation', 'rejected', 'searching', 'found', 'closed');

if (!$id || !$status || !in_array($status, $allowedStatuses)) {
    echo json_encode(array('success' => false, 'message' => 'Неверные параметры'));
    exit;
}

// Проверяем авторизацию
if (!$modx->user || !$modx->user->isAuthenticated()) {
    echo json_encode(array('success' => false, 'message' => 'Не авторизован'));
    exit;
}

// Проверяем права администратора
if (!$modx->user->isMember('Administrator')) {
    echo json_encode(array('success' => false, 'message' => 'Доступ только для администраторов'));
    exit;
}

$resource = $modx->getObject('modResource', $id);
if (!$resource) {
    echo json_encode(array('success' => false, 'message' => 'Объявление не найдено'));
    exit;
}

$reason = isset($_POST['deny_reason']) && is_string($_POST['deny_reason']) ? trim($_POST['deny_reason']) : '';
try {
    \Vpoisk\ReportStatus::change($modx, $resource, 'moderate', $status, $reason);
} catch (DomainException $e) {
    echo json_encode(['success'=>false, 'message'=>$e->getMessage()]);
    exit;
} catch (Throwable $e) {
    $modx->log(1, '[ReportStatus] Change failed for report ' . $id);
    echo json_encode(['success'=>false, 'message'=>'Не удалось изменить статус заявки.']);
    exit;
}

// Получаем текст статуса для отображения
$statusText = '';
switch ($status) {
    case 'moderation': $statusText = 'Модерация'; break;
    case 'rejected': $statusText = 'Отклонено'; break;
    case 'searching': $statusText = 'В поиске'; break;
    case 'found': $statusText = 'Найден'; break;
    case 'closed': $statusText = 'Закрыта'; break;
}

echo json_encode(array('success' => true, 'message' => 'Статус обновлен на "' . $statusText . '"'));
exit;
?>
