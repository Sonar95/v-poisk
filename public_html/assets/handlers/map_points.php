<?php
// Файл /assets/handlers/map_points.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';

require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';

header('Content-Type: application/json');

// Получаем точки
$points = array();

$tvCoordinates = $modx->getObject('modTemplateVar', array('name' => 'coordinates'));
$tvFullName = $modx->getObject('modTemplateVar', array('name' => 'full_name'));
$tvBirthDate = $modx->getObject('modTemplateVar', array('name' => 'birth_date'));
$tvMissingDate = $modx->getObject('modTemplateVar', array('name' => 'missing_date'));
$tvPhoto = $modx->getObject('modTemplateVar', array('name' => 'photo'));
$tvSearchStatus = $modx->getObject('modTemplateVar', array('name' => 'search_status'));

if ($tvCoordinates) {
    $categoryIds = array(5, 6, 25);
    
    $folders = $modx->getCollection('modResource', array(
        'parent:IN' => $categoryIds,
        'class_key' => 'modDocument',
        'deleted' => 0,
        'published' => 1
    ));
    
    $folderIds = array();
    foreach ($folders as $folder) {
        $folderIds[] = $folder->get('id');
    }
    
    $searchParentIds = array_merge($categoryIds, $folderIds);
    
    $resources = $modx->getCollection('modResource', array(
        'parent:IN' => $searchParentIds,
        'deleted' => 0,
        'published' => 1,
        'template' => 2
    ));
    
    foreach ($resources as $resource) {
        $id = $resource->get('id');
        
        // Проверяем статус - только "В поиске"
        $status = $tvSearchStatus ? $tvSearchStatus->getValue($id) : null;
        if ($status !== 'searching' || !\Vpoisk\ReportVisibility::isPublic($status, $resource->get('published'), $resource->get('deleted'))) continue;

        $coordsValue = $tvCoordinates->getValue($id);
        
        if (!empty($coordsValue)) {
            $coords = explode(',', $coordsValue);
            if (count($coords) == 2 && is_numeric(trim($coords[0])) && is_numeric(trim($coords[1]))) {
                $type = 'adult';
                
                // Имя
                $name = htmlspecialchars($resource->get('pagetitle'));
                if ($tvFullName) {
                    $fullName = $tvFullName->getValue($id);
                    if (!empty($fullName)) {
                        $name = htmlspecialchars($fullName);
                    }
                }
                
                // Фото
                $photoUrl = '';
                if ($tvPhoto) {
                    $photoValue = $tvPhoto->getValue($id);
                    if (!empty($photoValue) && file_exists(MODX_BASE_PATH . $photoValue)) {
                        $photoUrl = htmlspecialchars(reportPhotoUrl($photoValue), ENT_QUOTES, 'UTF-8');
                    }
                }
                
                // Год рождения
                $birthYear = '';
                if ($tvBirthDate) {
                    $birthDateValue = $tvBirthDate->getValue($id);
                    if (!empty($birthDateValue)) {
                        $birthYear = date('Y', strtotime($birthDateValue));
                    }
                }
                
                // Дата пропажи
                $missingDate = '';
                if ($tvMissingDate) {
                    $missingDateValue = $tvMissingDate->getValue($id);
                    if (!empty($missingDateValue)) {
                        $missingDate = date('d.m.Y', strtotime($missingDateValue));
                    }
                }
                
                // Ссылка на страницу
                $url = MODX_BASE_URL . 'index.php?id=' . $id;
                
                // Формируем балун с кликабельной ссылкой
                $balloon = '<div style="min-width:200px; max-width:280px;">';
                
                // Фото (кликабельное)
                if (!empty($photoUrl)) {
                    $balloon .= '<div style="text-align:center; margin-bottom:10px;">';
                    $balloon .= '<a href="' . $url . '" target="_blank" style="text-decoration:none;">';
                    $balloon .= '<img src="' . $photoUrl . '" alt="' . $name . '" loading="lazy" decoding="async" style="width:100%; max-height:180px; object-fit:cover; border-radius:8px; cursor:pointer;">';
                    $balloon .= '</a>';
                    $balloon .= '</div>';
                }
                
                // Имя (кликабельное)
                $balloon .= '<div style="font-weight:bold; font-size:16px; color:#023E8A; margin-bottom:8px;">';
                $balloon .= '<a href="' . $url . '" target="_blank" style="text-decoration:none; color:#023E8A;">' . $name . '</a>';
                $balloon .= '</div>';
                
                // Информация
                $balloon .= '<div style="font-size:13px; color:#555; line-height:1.6;">';
                if (!empty($birthYear)) {
                    $balloon .= '<div><strong>Год рождения:</strong> ' . $birthYear . '</div>';
                }
                if (!empty($missingDate)) {
                    $balloon .= '<div><strong>Дата пропажи:</strong> ' . $missingDate . '</div>';
                }
                $balloon .= '</div>';
                
                
                $balloon .= '</div>';
                
                // Определяем категорию
                $parentId = $resource->get('parent');
                if ($parentId == 5) {
                    $type = 'svo';
                } elseif ($parentId == 6) {
                    $type = 'children';
                } else {
                    $parent = $modx->getObject('modResource', $parentId);
                    if ($parent) {
                        $grandParentId = $parent->get('parent');
                        if ($grandParentId == 5) {
                            $type = 'svo';
                        } elseif ($grandParentId == 6) {
                            $type = 'children';
                        }
                    }
                }
                
                $points[] = array(
                    'coords' => array((float)trim($coords[0]), (float)trim($coords[1])),
                    'type' => $type,
                    'balloon' => $balloon,
                    'id' => $id
                );
            }
        }
    }
}

echo json_encode(array('success' => true, 'points' => $points));
exit;
?>