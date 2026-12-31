<?php
// Файл /assets/handlers/save_limit.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');

header('Content-Type: application/json');

// Получаем данные
$userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
$limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 3;

if (!$userId) {
    echo json_encode(array('success' => false, 'message' => 'Неверный ID пользователя'));
    exit;
}

// Получаем правильное имя таблицы
$table = $modx->getTableName('modUserProfile');
error_log("Table name: " . $table);

// Проверяем, существует ли поле post_limit
$sqlCheck = "SHOW COLUMNS FROM {$table} LIKE 'post_limit'";
$checkResult = $modx->query($sqlCheck);
error_log("Check SQL: " . $sqlCheck);

if ($checkResult && $checkResult->rowCount() == 0) {
    // Добавляем поле
    $sqlAdd = "ALTER TABLE {$table} ADD COLUMN `post_limit` INT(11) NOT NULL DEFAULT '3'";
    $modx->query($sqlAdd);
    error_log("Added post_limit column: " . $sqlAdd);
}

// Обновляем значение
$sql = "UPDATE {$table} SET `post_limit` = {$limit} WHERE `internalKey` = {$userId}";
error_log("Update SQL: " . $sql);

$result = $modx->query($sql);

if ($result) {
    echo json_encode(array('success' => true, 'message' => 'Лимит обновлен на ' . $limit));
} else {
    error_log("SQL Error: " . print_r($modx->errorInfo(), true));
    echo json_encode(array('success' => false, 'message' => 'Ошибка обновления лимита: ' . print_r($modx->errorInfo(), true)));
}
exit;
?>