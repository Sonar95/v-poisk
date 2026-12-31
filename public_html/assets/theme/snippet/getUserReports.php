<?php
require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';
// Сниппет getUserReports

$outputHtml = isset($output) ? (int)$output : 1;

if (!$modx->user || !$modx->user->isAuthenticated($modx->context->key)) {
    if ($outputHtml) {
        return '<div class="empty-state"><i class="fas fa-lock"></i><p>Авторизуйтесь для просмотра заявок</p></div>';
    }
    return '';
}

$userId = $modx->user->get('id');
$isAdmin = $modx->user->isMember('Administrator');

// Получение лимита напрямую из БД
$postLimit = 3;
$sql = "SELECT `post_limit` FROM `user_attributes` WHERE `internalKey` = {$userId}";
$result = $modx->query($sql);
if ($result && $row = $result->fetch(PDO::FETCH_ASSOC)) {
    $postLimit = (int)$row['post_limit'];
    if ($postLimit <= 0) $postLimit = 3;
}

// Для администратора - безлимит
if ($isAdmin) {
    $postLimit = -1;
}

// ID категорий
$categoryIds = array(5, 6, 25);

$folders = $modx->getCollection('modResource', array(
    'parent:IN' => $categoryIds,
    'class_key' => 'modDocument',
    'deleted' => 0,
    'published' => 1
));

$folderIds = array();
if (!empty($folders)) {
    foreach ($folders as $folder) {
        $folderIds[] = $folder->get('id');
    }
}

$searchParentIds = array_merge($categoryIds, $folderIds);

$c = $modx->newQuery('modResource');
$c->where(array(
    'createdby' => $userId,
    'parent:IN' => $searchParentIds,
    'deleted' => 0,
    // 'published' => 1,
    'template:!=' => 1
));
$c->sortby('createdon', 'DESC');

$resources = $modx->getCollection('modResource', $c);

if (!is_array($resources)) {
    $resources = array();
}

$totalCount = count($resources);
$foundCount = 0;
$searchingCount = 0;
$moderationCount = 0;
$activeCount = 0;

$tvStatus = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
if ($tvStatus && !empty($resources)) {
    foreach ($resources as $resource) {
        $val = $tvStatus->getValue($resource->get('id'));
        if ($val == 'found') {
            $foundCount++;
        } elseif ($val == 'searching') {
            $searchingCount++;
            $activeCount++;
        } elseif ($val == 'rejected') {
            $activeCount++;
        } elseif ($val == 'moderation') {
            $moderationCount++;
            $activeCount++;
        }
    }
}

// Использовано = только активные заявки (модерация + в поиске)
$usedCount = $activeCount;

// Остаток
if ($postLimit == -1) {
    $remainingCount = '∞';
    $postsPercentage = 0;
} else {
    $remainingCount = max(0, $postLimit - $usedCount);
    $postsPercentage = ($postLimit > 0 && $usedCount > 0) ? round(($usedCount / $postLimit) * 100) : 0;
    if ($postsPercentage > 100) $postsPercentage = 100;
}

// Устанавливаем плейсхолдеры для статистики
$modx->setPlaceholder('user.stats.total', $totalCount);
$modx->setPlaceholder('user.stats.found', $foundCount);
$modx->setPlaceholder('user.stats.searching', $searchingCount);
$modx->setPlaceholder('user.stats.moderation', $moderationCount);
$modx->setPlaceholder('user.stats.used', $usedCount);
$modx->setPlaceholder('user.stats.remaining', $remainingCount);
$modx->setPlaceholder('user.post_limit', $postLimit);
$modx->setPlaceholder('user.posts_remaining', $remainingCount);
$modx->setPlaceholder('user.posts_percentage', $postsPercentage);
$modx->setPlaceholder('user.is_admin', $isAdmin ? 1 : 0);

if ($isAdmin) {
    $modx->setPlaceholder('user.post_limit_display', '∞');
    $modx->setPlaceholder('user.posts_remaining_display', '∞');
} else {
    $modx->setPlaceholder('user.post_limit_display', $postLimit);
    $modx->setPlaceholder('user.posts_remaining_display', $remainingCount);
}

// Если не нужно выводить HTML, возвращаем пустую строку
if (!$outputHtml) {
    return '';
}

if (empty($resources)) {
    return '<div class="empty-state"><i class="fas fa-folder-open"></i><p>У вас пока нет заявок</p></div>';
}

$output = '';
foreach ($resources as $resource) {
    $id = $resource->get('id');
    $pagetitle = htmlspecialchars($resource->get('pagetitle'));
    $createdon = date('d.m.Y H:i', strtotime($resource->get('createdon')));
    $parentId = $resource->get('parent');
    $templateId = $resource->get('template');
    
    // Получаем publishedon для расчета времени поднятия
    $publishedon = $resource->get('publishedon');
    if (empty($publishedon) || $publishedon == '0000-00-00 00:00:00') {
        $publishedon = $resource->get('createdon');
    }
    
    // Вычисляем время до следующего поднятия
    $now = time();
    $publishedTimestamp = strtotime($publishedon);
    $hoursPassed = ($now - $publishedTimestamp) / 3600;
    $hoursLeft = max(0, 72 - $hoursPassed);
    
    $canBump = ($hoursPassed >= 72);
    $bumpAvailable = $canBump ? 'available' : 'disabled';
    
    // Форматируем оставшееся время
    if ($hoursLeft > 0) {
        $daysLeft = floor($hoursLeft / 24);
        $hoursLeftRemain = floor($hoursLeft % 24);
        $timeLeftText = '';
        if ($daysLeft > 0) {
            $timeLeftText .= $daysLeft . ' д. ';
        }
        $timeLeftText .= $hoursLeftRemain . ' ч.';
    } else {
        $timeLeftText = 'Доступно';
    }
    
    if ($templateId == 1) continue;
    if (preg_match('/^\d{4}_\d{2}$/', $pagetitle)) continue;
    
    // Определяем категорию
    $category = '';
    $categoryClass = '';
    
    if ($parentId == 5 || $parentId == 6 || $parentId == 25) {
        if ($parentId == 5) {
            $category = 'СВО';
            $categoryClass = 'svo';
        } elseif ($parentId == 6) {
            $category = 'Дети';
            $categoryClass = 'children';
        } elseif ($parentId == 25) {
            $category = 'Гражданские';
            $categoryClass = 'civilian';
        }
    } else {
        $parent = $modx->getObject('modResource', $parentId);
        if ($parent) {
            $grandParentId = $parent->get('parent');
            if ($grandParentId == 5) {
                $category = 'СВО';
                $categoryClass = 'svo';
            } elseif ($grandParentId == 6) {
                $category = 'Дети';
                $categoryClass = 'children';
            } elseif ($grandParentId == 25) {
                $category = 'Гражданские';
                $categoryClass = 'civilian';
            }
        }
    }
    
    // Получаем статус
    $status = 'moderation';
    $statusText = 'Модерация';
    if ($tvStatus) {
        $statusValue = $tvStatus->getValue($id);
        if (!empty($statusValue)) {
            $status = $statusValue;
            $statuses = array(
                'moderation' => 'Модерация',
                'rejected' => 'Отклонено',
                'searching' => 'В поиске',
                'found' => 'Найден',
                'closed' => 'Закрыта'
            );
            $statusText = isset($statuses[$status]) ? $statuses[$status] : $status;
        }
    }

    $isHidden = ($resource->get('published') == 0 || $status == 'closed');
    
    // Получаем фото
    $photo = '';
    $tvPhoto = $modx->getObject('modTemplateVar', array('name' => 'photo'));
    if ($tvPhoto) {
        $photoValue = $tvPhoto->getValue($id);
        if (!empty($photoValue)) {
            $photoPath = MODX_BASE_PATH . $photoValue;
            if (file_exists($photoPath)) {
                $photo = '<img class="report-photo" src="' . htmlspecialchars(reportPhotoUrl($photoValue), ENT_QUOTES, 'UTF-8') . '" alt="' . $pagetitle . '" width="100" height="100" loading="lazy" decoding="async">';
            }
        }
    }
    
    if (empty($photo)) {
        $photo = '<div class="report-photo no-photo" style="display: flex; align-items: center; justify-content: center;"><i class="fas fa-user-circle" style="font-size: 50px; color: #94a3b8;"></i></div>';
    }
    
    // Кнопки управления для автора (независимо от того, админ он или нет)
    $statusButtons = '';

    if ($isHidden) {
        // Если объявление скрыто, показываем только «Восстановить»
        $statusButtons = '
        <button class="btn-status-user btn-restore" onclick="restoreReport(' . $id . ')">
            <i class="fas fa-undo"></i> Восстановить
        </button>';
    } else {
        // Если не скрыто – показываем кнопки в зависимости от статуса
        if (!$isHidden && $status == 'searching') {
            $statusButtons .= '
            <button class="btn-status-user btn-found" onclick="userChangeStatus(' . $id . ', \'found\')">
                <i class="fas fa-check-circle"></i> Найден
            </button>';
        } elseif ($status == 'found') {
            $statusButtons .= '
            <button class="btn-status-user btn-unfound" onclick="userChangeStatus(' . $id . ', \'searching\')">
                <i class="fas fa-undo"></i> Не найден
            </button>';
        }
        // Кнопка «Скрыть» доступна для любых не скрытых статусов
        $statusButtons .= '
        <button class="btn-status-user btn-hide" onclick="hideReport(' . $id . ')">
            <i class="fas fa-eye-slash"></i> Скрыть
        </button>';
    }
    
// Кнопка "Поднять" (только для статусов "В поиске" и "Модерация")
$bumpButton = '';
$bumpInfoText = '';

    if (!$isHidden && $status == 'searching') {
        // Форматируем текст для bump-info
        if ($canBump) {
            $bumpInfoText = 'Доступно поднятие';
            $bumpButton = '
            <button class="btn-bump btn-bump-active" onclick="bumpReport(' . $id . ')" title="Поднять заявку в начало списка">
                <i class="fas fa-arrow-up"></i> Поднять
            </button>';
        } else {
            // Форматируем оставшееся время для bump-info
            $daysLeft = floor($hoursLeft / 24);
            $hoursLeftRemain = floor($hoursLeft % 24);
            $timeLeftText = '';
            if ($daysLeft > 0) {
                $timeLeftText .= $daysLeft . 'д. ';
            }
            $timeLeftText .= $hoursLeftRemain . 'ч.';
            
            $bumpInfoText = 'Через ' . $timeLeftText;
            // Неактивная кнопка с тултипом
            $bumpButton = '
            <button class="btn-bump btn-bump-disabled" disabled>
                <i class="fas fa-clock"></i> Поднять
                <span class="tooltip-text">Доступно через ' . $timeLeftText . '</span>
            </button>';
        }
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
    if ($denyReason !== '' && in_array($status, array('rejected', 'moderation'), true)) {
        $denyReasonHtml = '<div class="report-deny-reason"><strong>Причина отклонения</strong><p class="report-deny-reason__text">' . htmlspecialchars($denyReason, ENT_QUOTES, 'UTF-8') . '</p><small>Исправьте объявление через кнопку «Редактировать» и сохраните его для повторной модерации.</small></div>';
    }
    $output .= '
    <div class="report-card" data-id="' . $id . '">
        ' . $photo . '
        <div class="report-info">
            <div class="report-header">
                <h4>' . $pagetitle . '</h4>
                <span class="status status-' . $status . '">' . $statusText . '</span>
            </div>
            <div class="report-details">
                <span class="category category-' . $categoryClass . '"><i class="fas fa-tag"></i> ' . $category . '</span>
                <span class="date"><i class="fas fa-calendar-alt"></i> ' . $createdon . '</span>
                ' . ($bumpButton ? '<span class="bump-info"><i class="fas fa-arrow-up"></i> ' . $bumpInfoText . '</span>' : '') . '
            </div>
            ' . $denyReasonHtml . '
            <div class="report-actions">
                <div class="btn-group">
                    <a href="' . $url . '" class="btn-view" target="_blank"><i class="fas fa-eye"></i> Просмотр</a>
                    <button class="btn-edit" onclick="editReport(' . $id . ')"><i class="fas fa-edit"></i> Редактировать</button>
                </div>
                ' . ($bumpButton ? '<span class="divider"></span><div class="btn-group">' . $bumpButton . '</div>' : '') . '
                ' . ($statusButtons ? '<span class="divider"></span><div class="btn-group">' . $statusButtons . '</div>' : '') . '
            </div>
        </div>
    </div>';
}

if (empty($output)) {
    return '<div class="empty-state"><i class="fas fa-folder-open"></i><p>У вас пока нет заявок</p></div>';
}

return '<div class="reports-list-container">' . $output . '</div>';