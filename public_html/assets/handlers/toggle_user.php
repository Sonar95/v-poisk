<?php
// Файл /assets/handlers/toggle_user.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');

header('Content-Type: application/json');

$userId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$active = isset($_POST['active']) ? (int)$_POST['active'] : 1;

if (!$userId) {
    echo json_encode(array('success' => false, 'message' => 'Неверный ID пользователя'));
    exit;
}

// 1. Обновляем статус пользователя
$user = $modx->getObject('modUser', $userId);
if ($user) {
    $user->set('active', $active);
    $user->save();
}

// 2. При блокировке удаляем сессии пользователя
if ($active == 0) {
    // Получаем все сессии
    $sql = "SELECT id, data FROM session";
    $result = $modx->query($sql);
    $sessionsToDelete = array();
    
    if ($result) {
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
            // Ищем ID пользователя в данных сессии по паттерну "modx.user.2"
            if (strpos($row['data'], 'modx.user.' . $userId . '.') !== false) {
                $sessionsToDelete[] = $row['id'];
            }
        }
        
        if (!empty($sessionsToDelete)) {
            foreach ($sessionsToDelete as $sessionId) {
                $sqlDelete = "DELETE FROM session WHERE id = '{$sessionId}'";
                $modx->query($sqlDelete);
            }
        }
    }
}

$message = $active ? 'Пользователь разблокирован' : 'Пользователь заблокирован, сессия завершена';
echo json_encode(array('success' => true, 'message' => $message));
exit;
?>