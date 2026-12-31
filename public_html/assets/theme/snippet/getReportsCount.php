<?php
// Сниппет getReportsCount - возвращает количество заявок

$status = isset($status) ? $status : 'all';

// ID категорий
$categoryIds = array(5, 6, 25);

// Получаем все папки внутри категорий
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

// Объединяем ID категорий и ID папок
$searchParentIds = array_merge($categoryIds, $folderIds);

// Базовые условия
$conditions = array(
    'parent:IN' => $searchParentIds,
    'deleted' => 0,
    'published' => 1,
    'template:!=' => 1
);

// Если нужен подсчет по статусу
if ($status != 'all') {
    // Получаем все ресурсы и фильтруем по статусу через TV
    $resources = $modx->getCollection('modResource', $conditions);
    $count = 0;
    $tv = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
    if ($tv) {
        foreach ($resources as $resource) {
            $statusValue = $tv->getValue($resource->get('id'));
            if ($statusValue == $status) {
                $count++;
            }
        }
    }
    return $count;
}

// Простой подсчет всех ресурсов
$count = $modx->getCount('modResource', $conditions);
return $count;