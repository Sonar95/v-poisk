<?php
require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';
// Сниппет getAllReports - выводит все заявки (только для админов)

// Проверяем права администратора
if (!$modx->user->isMember('Administrator')) {
    return '<div class="empty-state"><i class="fas fa-lock"></i><p>Доступ ограничен</p></div>';
}

// Получаем параметры фильтрации
$category = isset($_REQUEST['category']) ? $_REQUEST['category'] : '';
$status = isset($_REQUEST['status']) ? $_REQUEST['status'] : '';
$search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';
$page = isset($_REQUEST['page']) ? max(1, (int)$_REQUEST['page']) : 1;
$reportsPerPageSetting = $modx->getObject('modSystemSetting', array('key' => 'reports_per_page'));
$limit = $reportsPerPageSetting ? (int)$reportsPerPageSetting->get('value') : 20;
if ($limit < 1 || $limit > 100) {
    $limit = 20;
}
$offset = ($page - 1) * $limit;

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

// Фильтр по категории
if (!empty($category)) {
    if (in_array($category, array(5, 6, 25))) {
        $categoryFolderIds = array();
        foreach ($folders as $folder) {
            if ($folder->get('parent') == $category) {
                $categoryFolderIds[] = $folder->get('id');
            }
        }
        $allParentIds = array_merge(array($category), $categoryFolderIds);
        $conditions['parent:IN'] = $allParentIds;
    } else {
        $conditions['parent'] = $category;
    }
}

// Получаем TV full_name
$tvFullName = $modx->getObject('modTemplateVar', array('name' => 'full_name'));

// Получаем ВСЕ ресурсы
$cAll = $modx->newQuery('modResource');
$cAll->where($conditions);
$cAll->sortby('createdon', 'DESC');
$allResources = $modx->getCollection('modResource', $cAll);

// Фильтруем по статусу и поиску
$filteredResources = array();
foreach ($allResources as $resource) {
    $id = $resource->get('id');
    $templateId = $resource->get('template');
    $pagetitle = $resource->get('pagetitle');
    
    // Пропускаем папки
    if ($templateId == 1) continue;
    if (preg_match('/^\d{4}_\d{2}$/', $pagetitle)) continue;
    
    // Поиск по TV full_name
    if (!empty($search) && $tvFullName) {
        $fullNameValue = $tvFullName->getValue($id);
        if (stripos($fullNameValue, $search) === false) {
            continue;
        }
    }
    
    // Получаем статус
    $statusValue = 'moderation';
    $tv = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
    if ($tv) {
        $val = $tv->getValue($id);
        if (!empty($val)) {
            $statusValue = $val;
        }
    }
    
    // Фильтр по статусу
    if (!empty($status) && $statusValue != $status) {
        continue;
    }
    
    $filteredResources[] = $resource;
}

// Общее количество после фильтрации
$total = count($filteredResources);

// Пагинация
$paginatedResources = array_slice($filteredResources, $offset, $limit);

if (empty($paginatedResources)) {
    return '<div class="empty-state"><i class="fas fa-folder-open"></i><p>Заявок не найдено</p></div>';
}

// Count visible published cards across categories for the authors on this page.
$authorIds = array();
foreach ($paginatedResources as $report) {
    $authorId = (int)$report->get('createdby');
    if ($authorId > 0) $authorIds[$authorId] = $authorId;
}
$publishedByAuthor = array();
$statusTv = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
if ($authorIds && $statusTv) {
    $counts = $modx->newQuery('modResource');
    $alias = $counts->getAlias();
    $counts->innerJoin('modTemplateVarResource', 'ReportStatus',
        'ReportStatus.contentid = ' . $alias . '.id AND ReportStatus.tmplvarid = ' . (int)$statusTv->get('id'));
    $counts->where(array(
        $alias . '.createdby:IN' => array_values($authorIds),
        $alias . '.parent:IN' => $searchParentIds,
        $alias . '.deleted' => 0,
        $alias . '.published' => 1,
        $alias . '.hidemenu' => 0,
        $alias . '.isfolder' => 0,
        $alias . '.template:!=' => 1,
        'ReportStatus.value:IN' => array('searching', 'found')
    ));
    $counts->select($alias . '.createdby, COUNT(DISTINCT ' . $alias . '.id) AS card_count');
    $counts->groupby($alias . '.createdby');
    if ($counts->prepare() && $counts->stmt->execute()) {
        $publishedByAuthor = $counts->stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}

$output = '';
foreach ($paginatedResources as $resource) {
    $id = $resource->get('id');
    $pagetitle = htmlspecialchars($resource->get('pagetitle'));
    $createdon = date('d.m.Y H:i', strtotime($resource->get('createdon')));
    $createdby = $resource->get('createdby');
    $parentId = $resource->get('parent');
    $templateId = $resource->get('template');
    
    // Получаем данные автора
    $authorName = '';
    $author = $modx->getObject('modUser', $createdby);
    if ($author) {
        $profile = $author->getOne('Profile');
        $authorName = $profile ? $profile->get('fullname') : $author->get('username');
    }
    
    // Определяем категорию
    $catName = '';
    $categoryClass = '';
    
    if ($parentId == 5 || $parentId == 6 || $parentId == 25) {
        if ($parentId == 5) {
            $catName = 'СВО';
            $categoryClass = 'svo';
        } elseif ($parentId == 6) {
            $catName = 'Дети';
            $categoryClass = 'children';
        } elseif ($parentId == 25) {
            $catName = 'Гражданские';
            $categoryClass = 'civilian';
        }
    } else {
        $parent = $modx->getObject('modResource', $parentId);
        if ($parent) {
            $grandParentId = $parent->get('parent');
            if ($grandParentId == 5) {
                $catName = 'СВО';
                $categoryClass = 'svo';
            } elseif ($grandParentId == 6) {
                $catName = 'Дети';
                $categoryClass = 'children';
            } elseif ($grandParentId == 25) {
                $catName = 'Гражданские';
                $categoryClass = 'civilian';
            }
        }
    }
    
    // Получаем статус
    $statusValue = 'moderation';
    $statusText = 'Модерация';
    $tv = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
    if ($tv) {
        $val = $tv->getValue($id);
        if (!empty($val)) {
            $statusValue = $val;
            $statuses = array(
                'moderation' => 'Модерация',
                'rejected' => 'Отклонено',
                'searching' => 'В поиске',
                'found' => 'Найден',
                'closed' => 'Закрыта'
            );
            $statusText = isset($statuses[$statusValue]) ? $statuses[$statusValue] : $statusValue;
        }
    }
    
    // Получаем ФИО из TV для отображения в поиске
    $fullNameDisplay = '';
    if ($tvFullName) {
        $fullNameDisplay = htmlspecialchars($tvFullName->getValue($id));
    }
    if (empty($fullNameDisplay)) {
        $fullNameDisplay = $pagetitle;
    }

    // Получаем фото
    $photo = '';
    $tvPhoto = $modx->getObject('modTemplateVar', array('name' => 'photo'));
    if ($tvPhoto) {
        $photoValue = $tvPhoto->getValue($id);
        if (!empty($photoValue)) {
            $photoPath = MODX_BASE_PATH . $photoValue;
            if (file_exists($photoPath)) {
                $photo = '<img class="report-photo" src="' . htmlspecialchars(reportPhotoUrl($photoValue), ENT_QUOTES, 'UTF-8') . '" alt="' . $fullNameDisplay . '" width="100" height="100" loading="lazy" decoding="async">';
            }
        }
    }
    
    if (empty($photo)) {
        $photo = '<div class="report-photo no-photo" style="display: flex; align-items: center; justify-content: center;"><i class="fas fa-user-circle" style="font-size: 50px; color: #94a3b8;"></i></div>';
    }
    
// Принудительно генерируем URL
$url = $modx->makeUrl($id, 'web', array(), 'full');

// Если URL пустой или невалидный, строим вручную из alias
if (empty($url) || strpos($url, 'index.php') !== false) {
    $resource = $modx->getObject('modResource', $id);
    if ($resource) {
        $alias = $resource->get('alias');
        $parentId = $resource->get('parent');
        
        // Получаем путь родителя
        $parentPath = '';
        if ($parentId) {
            $parent = $modx->getObject('modResource', $parentId);
            if ($parent) {
                $parentUri = $parent->get('uri');
                if (!empty($parentUri) && $parentUri != '/') {
                    $parentPath = rtrim($parentUri, '/') . '/';
                }
            }
        }
        
        if (!empty($alias)) {
            $url = MODX_BASE_URL . $parentPath . $alias . '/';
        } else {
            $url = MODX_BASE_URL . 'index.php?id=' . $id;
        }
    } else {
        $url = MODX_BASE_URL . 'index.php?id=' . $id;
    }
}
    
    $denyReason = (string)$resource->getTVValue('deny_reason');
    $denyReasonHtml = '';
    if ($denyReason !== '') {
        $denyReasonHtml = '<div class="report-deny-reason"><strong>Причина отклонения</strong><p class="report-deny-reason__text">' . htmlspecialchars($denyReason, ENT_QUOTES, 'UTF-8') . '</p></div>';
    }
    $output .= '
    <div class="report-card admin-report" data-id="' . $id . '">
        ' . $photo . '
        <div class="report-info">
            <div class="report-header">
                <h4>' . $fullNameDisplay . '</h4>
                <span class="status status-' . $statusValue . '">' . $statusText . '</span>
            </div>
            <div class="report-details">
                <span class="category category-' . $categoryClass . '"><i class="fas fa-tag"></i> ' . $catName . '</span>
                <span><i class="fas fa-user"></i> ' . htmlspecialchars($authorName) . '</span>
                <span><i class="fas fa-calendar-alt"></i> ' . $createdon . '</span>
                ' . ($author ? '<span class="report-author-count"><i class="fas fa-clone" aria-hidden="true"></i> <strong>' . (int)($publishedByAuthor[$createdby] ?? 0) . '</strong> — опубликовано карточек</span>' : '') . '
            </div>
            ' . $denyReasonHtml . '
            <div class="report-actions">
                <a href="' . $url . '" class="btn-view" target="_blank"><i class="fas fa-eye"></i> Просмотр</a>
                <button class="btn-edit" onclick="editReport(' . $id . ')"><i class="fas fa-edit"></i> Редактировать</button>
                <button class="btn-status" onclick="changeStatus(' . $id . ', \'' . $statusValue . '\')"><i class="fas fa-exchange-alt"></i> Сменить статус</button>
                <button class="btn-delete" onclick="deleteReport(' . $id . ')"><i class="fas fa-trash"></i> Удалить</button>
            </div>
        </div>
    </div>';
}

// Пагинация
$paginationHtml = '';
$totalPages = ceil($total / $limit);

if ($totalPages > 1) {
    $paginationHtml = '<div class="pagination-container">';
    
    if ($page > 1) {
        $paginationHtml .= '<button class="pagination-btn" data-page="1">&laquo; Первая</button>';
        $paginationHtml .= '<button class="pagination-btn" data-page="' . ($page - 1) . '">&lsaquo; Назад</button>';
    }
    
    $startPage = max(1, $page - 2);
    $endPage = min($totalPages, $page + 2);
    
    if ($startPage > 1) {
        $paginationHtml .= '<span class="pagination-dots">...</span>';
    }
    
    for ($i = $startPage; $i <= $endPage; $i++) {
        $activeClass = ($i == $page) ? 'active' : '';
        $paginationHtml .= '<button class="pagination-btn ' . $activeClass . '" data-page="' . $i . '">' . $i . '</button>';
    }
    
    if ($endPage < $totalPages) {
        $paginationHtml .= '<span class="pagination-dots">...</span>';
    }
    
    if ($page < $totalPages) {
        $paginationHtml .= '<button class="pagination-btn" data-page="' . ($page + 1) . '">Вперёд &rsaquo;</button>';
        $paginationHtml .= '<button class="pagination-btn" data-page="' . $totalPages . '">Последняя &raquo;</button>';
    }
    
    $paginationHtml .= '</div>';
}

// Формат AJAX-ответа задаёт ProfileHandler; сниппет возвращает только HTML.
return '<div class="reports-list-container">' . $output . '</div>' . $paginationHtml;