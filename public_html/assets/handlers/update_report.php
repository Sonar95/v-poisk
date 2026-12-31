<?php
// Файл /assets/handlers/update_report.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportStatus.php';
require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';

header('Content-Type: application/json');
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
$category = isset($_POST['category']) ? $_POST['category'] : '';

if (!$id) {
    echo json_encode(array('success' => false, 'message' => 'Неверный ID заявки'));
    exit;
}

if (!$modx->user || !$modx->user->isAuthenticated()) {
    echo json_encode(array('success' => false, 'message' => 'Не авторизован'));
    exit;
}

$resource = $modx->getObject('modResource', $id);
if (!\Vpoisk\ReportVisibility::isReport($resource)) {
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

$tvPhoto = $modx->getObject('modTemplateVar', array('name' => 'photo'));
$currentPhotos = reportPhotoList($id, $tvPhoto ? $tvPhoto->getValue($id) : '', $modx);
$removePhotos = isset($_POST['remove_photos']) && is_array($_POST['remove_photos']) ? $_POST['remove_photos'] : array();
$removePhotos = array_filter($removePhotos, function($path) use ($currentPhotos) {
    return is_string($path) && in_array($path, $currentPhotos, true);
});
$remainingPhotos = array_values(array_diff($currentPhotos, $removePhotos));
$photoOrder = isset($_POST['photo_order']) && is_array($_POST['photo_order']) ? $_POST['photo_order'] : array();
try {
    $incomingPhotos = reportPhotoIncoming(isset($_FILES['photos']) ? $_FILES['photos'] : (isset($_FILES['photo']) ? $_FILES['photo'] : null));
} catch (RuntimeException $e) {
    echo json_encode(array('success' => false, 'message' => $e->getMessage()));
    exit;
}
if (count($remainingPhotos) + count($incomingPhotos) > 12) {
    echo json_encode(array('success' => false, 'message' => 'В заявке может быть не более 12 фотографий.'));
    exit;
}

// A reader must never see edited fields with the old approval.
if (!$modx->beginTransaction()) {
    echo json_encode(['success'=>false, 'message'=>'Не удалось начать сохранение.']);
    exit;
}
$newPhotos = [];
try {
    $row = \Vpoisk\ReportVisibility::lookup($modx, $id, true);
    if (!$row || $row['deleted'] || (!$isAdmin && (int)$row['createdby'] !== (int)$modx->user->get('id'))) {
        throw new RuntimeException('Заявка недоступна.');
    }
    $resubmit = !$isAdmin || ($isAuthor && $row['status'] === 'rejected');
    if ($resubmit) \Vpoisk\ReportStatus::write($modx, $id, 'moderation');
    // Обновляем pagetitle
    if (!empty($full_name)) {
        $resource->set('pagetitle', $full_name);
        $resource->set('longtitle', $full_name);
        if (!$resource->save()) throw new RuntimeException('Ошибка сохранения поля.');
    }

    // Обновляем TV параметры (общие для всех)
    $tvNames = array('full_name', 'birth_date', 'missing_date', 'city', 'location', 'coordinates', 'features', 'special_features', 'citizenship', 'description_full');
    foreach ($tvNames as $tvName) {
        $tv = $modx->getObject('modTemplateVar', array('name' => $tvName));
        if ($tv && isset($_POST[$tvName])) {
            $tv->setValue($id, $_POST[$tvName]);
            if (!$tv->save()) throw new RuntimeException('Ошибка сохранения поля.');
        }
    }

    // Поле "Был одет" - только для детей и гражданских
    if ($category == 'children' || $category == 'civilian') {
        $tvClothing = $modx->getObject('modTemplateVar', array('name' => 'clothing'));
        if ($tvClothing && isset($_POST['clothing'])) {
            $tvClothing->setValue($id, $_POST['clothing']);
            if (!$tvClothing->save()) throw new RuntimeException('Ошибка сохранения поля.');
        }
    } else {
        // Для СВО - если есть значение, сохраняем, иначе оставляем как есть
        if (isset($_POST['clothing']) && !empty($_POST['clothing'])) {
            $tvClothing = $modx->getObject('modTemplateVar', array('name' => 'clothing'));
            if ($tvClothing) {
                $tvClothing->setValue($id, $_POST['clothing']);
                if (!$tvClothing->save()) throw new RuntimeException('Ошибка сохранения поля.');
            }
        }
    }

    // Специфичные поля для СВО
    $svoFields = array('svo_combat_mission', 'svo_mission_date', 'military_unit', 'call_sign', 'last_contact_date', 'missing_since_date', 'troop_type', 'direction');
    foreach ($svoFields as $tvName) {
        $tv = $modx->getObject('modTemplateVar', array('name' => $tvName));
        if ($tv && isset($_POST[$tvName])) {
            $tv->setValue($id, $_POST[$tvName]);
            if (!$tv->save()) throw new RuntimeException('Ошибка сохранения поля.');
        }
    }
    if ($incomingPhotos || $removePhotos || $photoOrder) {
        $newPhotos = reportPhotoStore($id, array(), $incomingPhotos);
        $photos = array();
        foreach ($photoOrder as $reference) {
            if (!is_string($reference)) continue;
            if (strpos($reference, 'existing:') === 0) {
                $path = substr($reference, strlen('existing:'));
                if (in_array($path, $remainingPhotos, true) && !in_array($path, $photos, true)) $photos[] = $path;
            } elseif (preg_match('/^new:([0-9]+)$/', $reference, $match)) {
                $index = (int)$match[1];
                if (isset($newPhotos[$index]) && !in_array($newPhotos[$index], $photos, true)) $photos[] = $newPhotos[$index];
            }
        }
        foreach (array_merge($remainingPhotos, $newPhotos) as $path) {
            if (!in_array($path, $photos, true)) $photos[] = $path;
        }
        reportPhotoSave($modx, $id, $photos);
    }
    if (!$modx->commit()) throw new RuntimeException('Ошибка сохранения.');
} catch (Throwable $error) {
    $modx->rollBack();
    foreach ($newPhotos as $path) {
        if (strpos($path, 'assets/uploads/missing/' . $id . '/') === 0) @unlink(MODX_BASE_PATH . $path);
    }
    $modx->log(1, '[ReportStatus] Edit failed for report ' . $id);
    echo json_encode(['success'=>false,'message'=>'Не удалось сохранить изменения заявки.']);
    exit;
}
\Vpoisk\ReportVisibility::afterChange($modx, $resource);
if ($resubmit) {
    $profileResource = $modx->getObject('modResource', 3);
    if ($profileResource) $profileResource->clearCache('web');
}
// Only remove the previous files after all TV writes have committed.
foreach ($removePhotos as $removedPath) {
    $prefix = 'assets/uploads/missing/' . $id . '/';
    if (strpos($removedPath, $prefix) === 0 && preg_match('~^[a-zA-Z0-9._-]+$~', substr($removedPath, strlen($prefix)))) {
        $filePath = MODX_BASE_PATH . $removedPath;
        if (is_file($filePath)) @unlink($filePath);
    }
}

// Progressive fallback: if JavaScript is unavailable or failed before binding
// the form handler, a regular POST still returns the user to the proper tab.
if (!$isAjax) {
    $returnTab = $isAdmin ? 'admin' : 'objects';
    header('Location: /index.php?id=3&tab=' . $returnTab, true, 303);
    exit;
}

echo json_encode(array('success' => true, 'message' => $resubmit ? 'Заявка обновлена и отправлена на повторную модерацию' : 'Заявка успешно обновлена'));
exit;
