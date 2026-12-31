<?php
// Файл /assets/handlers/delete_report.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';

header('Content-Type: application/json');

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if (!$id) {
    echo json_encode(array('success' => false, 'message' => 'Неверный ID'));
    exit;
}

if (!$modx->user || !$modx->user->isAuthenticated()) {
    echo json_encode(array('success' => false, 'message' => 'Не авторизован'));
    exit;
}

if (!$modx->user->isMember('Administrator')) {
    echo json_encode(array('success' => false, 'message' => 'Доступ запрещен'));
    exit;
}

$resource = $modx->getObject('modResource', $id);
if (!\Vpoisk\ReportVisibility::isReport($resource)) {
    echo json_encode(array('success' => false, 'message' => 'Заявка не найдена'));
    exit;
}

// Удаляем фото
$photoDir = MODX_BASE_PATH . 'assets/uploads/missing/' . $id;
if (file_exists($photoDir)) {
    $files = glob($photoDir . '/*');
    foreach ($files as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($photoDir);
}

// Удаляем ресурс
if ($resource->remove()) {
    \Vpoisk\ReportVisibility::afterChange($modx, $resource, true);
    echo json_encode(array('success' => true, 'message' => 'Заявка удалена'));
} else {
    echo json_encode(array('success' => false, 'message' => 'Ошибка удаления'));
}
exit;
?>