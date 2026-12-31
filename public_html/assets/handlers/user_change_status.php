<?php
// Файл /assets/handlers/user_change_status.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportStatus.php';

header('Content-Type: application/json');

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$action = isset($_POST['action']) ? $_POST['action'] : 'change_status'; // change_status, hide, restore

if (!$id) {
    echo json_encode(['success' => false, 'message' => 'Неверный ID']);
    exit;
}

if (!$modx->user || !$modx->user->isAuthenticated()) {
    echo json_encode(['success' => false, 'message' => 'Не авторизован']);
    exit;
}

$resource = $modx->getObject('modResource', $id);
if (!$resource) {
    echo json_encode(['success' => false, 'message' => 'Заявка не найдена']);
    exit;
}

$isAdmin = $modx->user->isMember('Administrator');
$isAuthor = ($resource->get('createdby') == $modx->user->get('id'));

if (!$isAdmin && !$isAuthor) {
    echo json_encode(['success' => false, 'message' => 'Доступ запрещён']);
    exit;
}

if (!in_array($action, ['hide','restore','change_status'], true)) {
    echo json_encode(['success'=>false, 'message'=>'Неизвестное действие.']);
    exit;
}
$status = isset($_POST['status']) && is_string($_POST['status']) ? $_POST['status'] : '';
try {
    \Vpoisk\ReportStatus::change($modx, $resource, $action, $status);
} catch (DomainException $e) {
    echo json_encode(['success'=>false, 'message'=>$e->getMessage()]);
    exit;
} catch (Throwable $e) {
    $modx->log(1, '[ReportStatus] Change failed for report ' . $id);
    echo json_encode(['success'=>false, 'message'=>'Не удалось изменить статус заявки.']);
    exit;
}
$messages = [
    'hide' => 'Объявление скрыто',
    'restore' => 'Объявление восстановлено и отправлено на модерацию',
    'change_status' => 'Статус изменен на "' . ($status === 'found' ? 'Найден' : 'В поиске') . '"',
];
echo json_encode(['success'=>true,'message'=>$messages[$action]]);
exit;
