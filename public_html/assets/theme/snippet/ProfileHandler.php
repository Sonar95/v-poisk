<?php
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';
// Сниппет ProfileHandler - обрабатывает AJAX запросы личного кабинета

// ========== ПРОВЕРКА AJAX ЗАПРОСА ==========
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

if (!$isAjax) {
    if (!empty($scriptProperties['feedInitial'])) {
        $scriptProperties['mode'] = 'initial';
        return include MODX_ASSETS_PATH . 'theme/snippet/FeedResources.php';
    }
    return '';
}

header('Content-Type: application/json');

// ========== ПОЛУЧАЕМ ACTION ==========
$action = isset($_POST['action']) ? $_POST['action'] : '';

// Список действий, требующих авторизации
$protectedActions = ['update_profile', 'change_password', 'create_missing', 'get_user_reports', 'get_user_limit', 'delete_report', 'bump_report', 'get_admin_settings', 'save_admin_settings', 'get_missing_directions', 'clear_site_cache'];

// Проверка авторизации только для защищенных действий
if (in_array($action, $protectedActions)) {
    if (!$modx->user || !$modx->user->isAuthenticated($modx->context->key)) {
        echo json_encode(array('success' => false, 'message' => 'Не авторизован'));
        exit;
    }
}

// ========== ПОЛУЧАЕМ ACTION ==========
$action = isset($_POST['action']) ? $_POST['action'] : '';

$user = $modx->user;
$profile = $user->Profile;

function makeAlias($string) {
    $string = mb_strtolower($string, 'UTF-8');
    $translit = array(
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd',
        'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i',
        'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n',
        'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't',
        'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch',
        'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '',
        'э' => 'e', 'ю' => 'yu', 'я' => 'ya'
    );
    $string = strtr($string, $translit);
    $string = preg_replace('/[^a-z0-9-]/', '-', $string);
    $string = preg_replace('/-+/', '-', $string);
    $string = trim($string, '-');
    return $string;
}


// ========== ПОЛУЧЕНИЕ ЛЕНТЫ ==========
if ($action == 'get_feed') {
    $scriptProperties['mode'] = 'json';
    echo include MODX_ASSETS_PATH . 'theme/snippet/FeedResources.php';
    exit;
}
if ($action == 'get_map_points') {
    header('Content-Type: application/json');
    
    $points = array();
    
    $tvCoordinates = $modx->getObject('modTemplateVar', array('name' => 'coordinates'));
    $tvFullName = $modx->getObject('modTemplateVar', array('name' => 'full_name'));
    $tvMissingDate = $modx->getObject('modTemplateVar', array('name' => 'missing_date'));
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
            $status = $tvSearchStatus ? $tvSearchStatus->getValue($id) : null;
            if ($status !== 'searching' || !\Vpoisk\ReportVisibility::isPublic($status, $resource->get('published'), $resource->get('deleted'))) continue;
            $coordsValue = $tvCoordinates->getValue($id);
            
            if (!empty($coordsValue)) {
                $coords = explode(',', $coordsValue);
                if (count($coords) == 2 && is_numeric(trim($coords[0])) && is_numeric(trim($coords[1]))) {
                    $type = 'adult';
                    $balloon = htmlspecialchars($resource->get('pagetitle'));
                    
                    if ($tvFullName) {
                        $fullName = $tvFullName->getValue($id);
                        if (!empty($fullName)) {
                            $balloon = htmlspecialchars($fullName);
                        }
                    }
                    
                    $parentId = $resource->get('parent');
                    if ($parentId == 5) {
                        $type = 'svo';
                    } elseif ($parentId == 6) {
                        $type = 'children';
                    } elseif ($parentId == 25) {
                        $type = 'adult';
                    } else {
                        $parent = $modx->getObject('modResource', $parentId);
                        if ($parent) {
                            $grandParentId = $parent->get('parent');
                            if ($grandParentId == 5) $type = 'svo';
                            elseif ($grandParentId == 6) $type = 'children';
                            elseif ($grandParentId == 25) $type = 'adult';
                        }
                    }
                    
                    if ($tvMissingDate) {
                        $missingDate = $tvMissingDate->getValue($id);
                        if (!empty($missingDate)) {
                            $balloon .= '<br><strong>Дата пропажи:</strong> ' . date('d.m.Y', strtotime($missingDate));
                        }
                    }
                    
                    $points[] = array(
                        'coords' => array((float)trim($coords[0]), (float)trim($coords[1])),
                        'type' => 'oper',
                        'balloon' => $balloon . '<br><span style="color:#FF6D00;font-weight:bold;">Активный поиск</span>',
                        'id' => $id
                    );
                    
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
}

// ========== ПОДНЯТИЕ ЗАЯВКИ ==========
if ($action == 'bump_report') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    
    if (!$id) {
        echo json_encode(array('success' => false, 'message' => 'Неверный ID заявки'));
        exit;
    }
    
    $resource = $modx->getObject('modResource', $id);
    if (!$resource) {
        echo json_encode(array('success' => false, 'message' => 'Заявка не найдена'));
        exit;
    }
    
    $isAdmin = $modx->user->isMember('Administrator');
    $isAuthor = ($resource->get('createdby') == $modx->user->get('id'));
    
    if (!$isAdmin && !$isAuthor) {
        echo json_encode(array('success' => false, 'message' => 'Доступ запрещен'));
        exit;
    }
    
    $tvStatus = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
    $status = 'moderation';
    if ($tvStatus) {
        $statusValue = $tvStatus->getValue($id);
        if (!empty($statusValue)) {
            $status = $statusValue;
        }
    }
    
    if ($status != 'searching' && $status != 'moderation' && $status != 'rejected') {
        echo json_encode(array(
            'success' => false, 
            'message' => 'Поднять можно только активные заявки (В поиске или На модерации)'
        ));
        exit;
    }
    
    $publishedon = $resource->get('publishedon');
    if (empty($publishedon) || $publishedon == '0000-00-00 00:00:00') {
        $publishedon = $resource->get('createdon');
    }
    
    $now = time();
    $publishedTimestamp = strtotime($publishedon);
    $hoursPassed = ($now - $publishedTimestamp) / 3600;
    
    if (!$isAdmin && $hoursPassed < 72) {
        $hoursLeft = ceil(72 - $hoursPassed);
        $daysLeft = floor($hoursLeft / 24);
        $hoursLeftRemain = $hoursLeft % 24;
        $timeLeftText = '';
        if ($daysLeft > 0) {
            $timeLeftText .= $daysLeft . ' д. ';
        }
        $timeLeftText .= $hoursLeftRemain . ' ч.';
        
        echo json_encode(array(
            'success' => false, 
            'message' => 'Поднятие доступно через ' . $timeLeftText
        ));
        exit;
    }
    
    $resource->set('publishedon', date('Y-m-d H:i:s'));
    $resource->set('editedon', date('Y-m-d H:i:s'));
    
    if ($resource->save()) {
        $resource->clearCache((string)$resource->get('context_key') ?: $modx->context->key);
        
        echo json_encode(array(
            'success' => true, 
            'message' => 'Заявка успешно поднята!'
        ));
    } else {
        echo json_encode(array(
            'success' => false, 
            'message' => 'Ошибка при поднятии заявки'
        ));
    }
    exit;
}

// ========== АКТУАЛЬНАЯ СТАТИСТИКА (АДМИН) ==========
if ($action == 'get_statistics') {
    if (!$modx->user || !$modx->user->isMember('Administrator')) {
        http_response_code(403);
        echo json_encode(array('success' => false, 'message' => 'Доступ ограничен'));
        exit;
    }

    echo json_encode(array(
        'success' => true,
        'total' => (int)$modx->runSnippet('getReportsCount', array('status' => 'all')),
        'searching' => (int)$modx->runSnippet('getReportsCount', array('status' => 'searching')),
        'found' => (int)$modx->runSnippet('getReportsCount', array('status' => 'found')),
        'users' => (int)$modx->runSnippet('getUsersCount'),
    ));
    exit;
}

// ========== ПОЛУЧЕНИЕ ВСЕХ ПОЛЬЗОВАТЕЛЕЙ (АДМИН) ==========
if ($action == 'get_all_users') {
    $search = isset($_POST['search']) ? trim($_POST['search']) : '';
    $_REQUEST['search'] = $search;
    
    $html = $modx->runSnippet('getAllUsers');
    echo json_encode(array('success' => true, 'html' => $html));
    exit;
}

// ========== ПОЛУЧЕНИЕ ЛИМИТА ПОЛЬЗОВАТЕЛЯ ==========
if ($action == 'get_user_limit') {
    $userId = $modx->user->get('id');
    $isAdmin = $modx->user->isMember('Administrator');
    
    $postLimit = 3;
    $sql = "SELECT `post_limit` FROM `user_attributes` WHERE `internalKey` = {$userId}";
    $result = $modx->query($sql);
    if ($result && $row = $result->fetch(PDO::FETCH_ASSOC)) {
        $postLimit = (int)$row['post_limit'];
        if ($postLimit <= 0) $postLimit = 3;
    }
    
    if ($isAdmin) {
        $postLimit = -1;
    }
    
    $tvStatus = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
    $activeCount = 0;
    
    $resources = $modx->getCollection('modResource', array(
        'createdby' => $userId,
        'deleted' => 0,
        'published' => 1,
        'template:!=' => 1
    ));
    
    if ($tvStatus) {
        foreach ($resources as $resource) {
            $val = $tvStatus->getValue($resource->get('id'));
            if ($val == 'moderation' || $val == 'searching' || $val == 'rejected') {
                $activeCount++;
            }
        }
    }
    
    if ($postLimit == -1) {
        $remaining = '∞';
        $percentage = 0;
        $displayLimit = '∞';
    } else {
        $remaining = max(0, $postLimit - $activeCount);
        $percentage = ($postLimit > 0 && $activeCount > 0) ? round(($activeCount / $postLimit) * 100) : 0;
        if ($percentage > 100) $percentage = 100;
        $displayLimit = $postLimit;
    }
    
    echo json_encode(array(
        'success' => true,
        'used' => $activeCount,
        'limit' => $displayLimit,
        'remaining' => $remaining,
        'percentage' => $percentage
    ));
    exit;
}

// ========== ПОЛУЧЕНИЕ ЗАЯВОК ПОЛЬЗОВАТЕЛЯ ==========
if ($action == 'get_user_reports') {
    $userId = $modx->user->get('id');
    $_REQUEST['user_id'] = $userId;
    
    $html = $modx->runSnippet('getUserReports');
    echo json_encode(array('success' => true, 'html' => $html));
    exit;
}

// ========== РЕГИОНЫ ПРОПАЖИ ДЛЯ ФОРМЫ СОЗДАНИЯ ==========
if ($action == 'get_missing_directions') {
    require_once MODX_ASSETS_PATH . 'theme/snippet/MissingDirections.php';
    echo json_encode(array('success' => true, 'directions' => getMissingDirections($modx)));
    exit;
}

// ========== НАСТРОЙКИ АДМИНИСТРАТОРА ==========
if ($action == 'clear_site_cache') {
    if (!$modx->user->isMember('Administrator')) {
        echo json_encode(array('success' => false, 'message' => 'Доступ только для администратора'));
        exit;
    }

    $cacheResults = array();
    $modx->cacheManager->refresh(array(
        'resource' => array(),
        'scripts' => array(),
    ), $cacheResults);
    $failed = array();
    if (empty($cacheResults['resource'])) $failed[] = 'страниц';
    if (empty($cacheResults['scripts'])) $failed[] = 'скриптов';
    if ($failed) {
        echo json_encode(array(
            'success' => false,
            'message' => 'Не удалось очистить кэш ' . implode(' и ', $failed),
        ));
        exit;
    }
    echo json_encode(array('success' => true, 'message' => 'Кэш страниц и скриптов сайта сброшен'));
    exit;
}

if ($action == 'get_admin_settings' || $action == 'save_admin_settings') {
    if (!$modx->user->isMember('Administrator')) {
        echo json_encode(array('success' => false, 'message' => 'Доступ только для администратора'));
        exit;
    }

    require_once MODX_ASSETS_PATH . 'theme/snippet/MissingDirections.php';
    $setting = $modx->getObject('modSystemSetting', array('key' => 'reports_per_page'));
    $directionsSetting = $modx->getObject('modSystemSetting', array('key' => 'missing_directions'));

    if ($action == 'save_admin_settings') {
        $reportsPerPage = isset($_POST['reports_per_page']) ? (int)$_POST['reports_per_page'] : 20;
        if ($reportsPerPage < 1 || $reportsPerPage > 100) {
            echo json_encode(array('success' => false, 'message' => 'Количество заявок должно быть от 1 до 100'));
            exit;
        }
        if (!isset($_POST['missing_directions']) || !is_string($_POST['missing_directions'])) {
            echo json_encode(array('success' => false, 'message' => 'Укажите регионы пропажи'));
            exit;
        }
        $directions = normalizeMissingDirections($_POST['missing_directions']);
        if (!$directions || count($directions) > 100) {
            echo json_encode(array('success' => false, 'message' => 'Укажите от 1 до 100 регионов, каждый с новой строки'));
            exit;
        }
        foreach ($directions as $direction) {
            if (mb_strlen($direction, 'UTF-8') > 100) {
                echo json_encode(array('success' => false, 'message' => 'Название региона не должно превышать 100 символов'));
                exit;
            }
        }
        $directionsText = implode("\n", $directions);

        if (!$setting) {
            $setting = $modx->newObject('modSystemSetting');
            $setting->set('key', 'reports_per_page');
            $setting->set('xtype', 'numberfield');
            $setting->set('namespace', 'core');
            $setting->set('area', 'site');
        }

        $setting->set('value', (string)$reportsPerPage);
        if (!$setting->save()) {
            echo json_encode(array('success' => false, 'message' => 'Не удалось сохранить количество заявок'));
            exit;
        }

        if (!$directionsSetting) {
            $directionsSetting = $modx->newObject('modSystemSetting');
            $directionsSetting->set('key', 'missing_directions');
            $directionsSetting->set('xtype', 'textarea');
            $directionsSetting->set('namespace', 'core');
            $directionsSetting->set('area', 'site');
        }
        $directionsSetting->set('value', $directionsText);
        if (!$directionsSetting->save()) {
            echo json_encode(array('success' => false, 'message' => 'Не удалось сохранить регионы пропажи'));
            exit;
        }

        $modx->setOption('reports_per_page', (string)$reportsPerPage);
        $modx->setOption('missing_directions', $directionsText);
        $modx->cacheManager->refresh();
        echo json_encode(array(
            'success' => true,
            'message' => 'Настройки сохранены',
            'reports_per_page' => $reportsPerPage,
            'missing_directions' => $directionsText,
        ));
        exit;
    }

    $reportsPerPage = $setting ? (int)$setting->get('value') : 20;
    if ($reportsPerPage < 1 || $reportsPerPage > 100) {
        $reportsPerPage = 20;
    }

    echo json_encode(array(
        'success' => true,
        'reports_per_page' => $reportsPerPage,
        'missing_directions' => implode("\n", getMissingDirections($modx)),
    ));
    exit;
}

// ========== ПОЛУЧЕНИЕ ВСЕХ ЗАЯВОК (АДМИН) ==========
if ($action == 'get_all_reports') {
    $category = isset($_POST['category']) ? $_POST['category'] : '';
    $status = isset($_POST['status']) ? $_POST['status'] : '';
    $search = isset($_POST['search']) ? $_POST['search'] : '';
    $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
    
    $_REQUEST['category'] = $category;
    $_REQUEST['status'] = $status;
    $_REQUEST['search'] = $search;
    $_REQUEST['page'] = $page;
    
    $html = $modx->runSnippet('getAllReports');
    echo json_encode(array('success' => true, 'html' => $html));
    exit;
}

// ========== ОБНОВЛЕНИЕ ПРОФИЛЯ ==========
if ($action == 'update_profile') {
    if ($profile) {
        $fullname = isset($_POST['fullname']) ? $_POST['fullname'] : $profile->get('fullname');
        $phone = isset($_POST['phone']) ? $_POST['phone'] : $profile->get('phone');
        $about = isset($_POST['about']) ? $_POST['about'] : $profile->get('about');
        
        $profile->set('fullname', $fullname);
        $profile->set('phone', $phone);
        $profile->set('about', $about);
        
        if ($profile->save()) {
            echo json_encode(array('success' => true, 'message' => 'Профиль обновлен'));
        } else {
            echo json_encode(array('success' => false, 'message' => 'Ошибка сохранения'));
        }
    } else {
        echo json_encode(array('success' => false, 'message' => 'Профиль не найден'));
    }
    exit;
}

// ========== УДАЛЕНИЕ ЗАЯВКИ (АДМИН) ==========
if ($action == 'delete_report') {
    header('Content-Type: application/json');
    
    if (!$modx->user->isMember('Administrator')) {
        echo json_encode(array('success' => false, 'message' => 'Доступ запрещен'));
        exit;
    }
    
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    
    if (!$id) {
        echo json_encode(array('success' => false, 'message' => 'Неверный ID заявки'));
        exit;
    }
    
    $resource = $modx->getObject('modResource', $id);
    if (!\Vpoisk\ReportVisibility::isReport($resource)) {
        echo json_encode(array('success' => false, 'message' => 'Заявка не найдена'));
        exit;
    }
    
    $photoDir = MODX_BASE_PATH . '/assets/uploads/missing/' . $id;
    if (file_exists($photoDir)) {
        $files = glob($photoDir . '/*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($photoDir);
    }
    
    if ($resource->remove()) {
        \Vpoisk\ReportVisibility::afterChange($modx, $resource, true);
        echo json_encode(array('success' => true, 'message' => 'Заявка удалена'));
    } else {
        echo json_encode(array('success' => false, 'message' => 'Ошибка удаления'));
    }
    exit;
}

// ========== СМЕНА ПАРОЛЯ ==========
if ($action == 'change_password') {
    $current = isset($_POST['current_password']) ? $_POST['current_password'] : '';
    $new = isset($_POST['new_password']) ? $_POST['new_password'] : '';
    $confirm = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    
    if ($new !== $confirm) {
        echo json_encode(array('success' => false, 'message' => 'Новые пароли не совпадают'));
        exit;
    }
    
    if (strlen($new) < 6) {
        echo json_encode(array('success' => false, 'message' => 'Пароль должен быть не менее 6 символов'));
        exit;
    }
    
    if (!$user->passwordMatches($current)) {
        echo json_encode(array('success' => false, 'message' => 'Неверный текущий пароль'));
        exit;
    }
    
    $user->set('password', $new);
    if ($user->save()) {
        echo json_encode(array('success' => true, 'message' => 'Пароль изменен'));
    } else {
        echo json_encode(array('success' => false, 'message' => 'Ошибка смены пароля'));
    }
    exit;
}

// ========== СОЗДАНИЕ ЗАЯВКИ ==========
if ($action == 'create_missing') {
    require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';
    try {
        $incomingPhotos = reportPhotoIncoming(isset($_FILES['photos']) ? $_FILES['photos'] : (isset($_FILES['photo']) ? $_FILES['photo'] : null));
    } catch (RuntimeException $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()));
        exit;
    }
    
    $type = isset($_POST['type']) ? $_POST['type'] : '';
    $full_name = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
    $birth_date = isset($_POST['birth_date']) ? trim($_POST['birth_date']) : '';
    $missing_date = isset($_POST['missing_date']) ? trim($_POST['missing_date']) : '';
    $city = isset($_POST['city']) ? trim($_POST['city']) : '';
    $location = isset($_POST['location']) ? trim($_POST['location']) : '';
    $coordinates = isset($_POST['coordinates']) ? trim($_POST['coordinates']) : '';
    $features = isset($_POST['features']) ? trim($_POST['features']) : '';
    $special_features = isset($_POST['special_features']) ? trim($_POST['special_features']) : '';
    $clothing = isset($_POST['clothing']) ? trim($_POST['clothing']) : '';
    $citizenship = isset($_POST['citizenship']) ? trim($_POST['citizenship']) : '';
    $description_full = isset($_POST['description_full']) ? trim($_POST['description_full']) : '';
    
    if (empty($full_name)) {
        echo json_encode(array('success' => false, 'message' => 'Заполните ФИО'));
        exit;
    }
    
    if (empty($type) || !in_array($type, array('svo', 'children', 'civilian'))) {
        echo json_encode(array('success' => false, 'message' => 'Выберите категорию'));
        exit;
    }
    
    if ($type == 'children' || $type == 'civilian') {
        if (empty($missing_date)) {
            echo json_encode(array('success' => false, 'message' => 'Укажите дату пропажи'));
            exit;
        }
        if (empty($city)) {
            echo json_encode(array('success' => false, 'message' => 'Укажите город пропажи'));
            exit;
        }
    }
    
    $normalizeName = static function ($name) {
        $letters = preg_replace('/[^\p{L}]+/u', '', (string)$name);
        return strtr(mb_strtolower($letters ?? '', 'UTF-8'), [
            'ё' => 'е', 'й' => 'и', 'ь' => '', 'ъ' => ''
        ]);
    };
    $nameKey = $normalizeName($full_name);
    if ($nameKey === '') {
        echo json_encode(['success' => false, 'message' => 'Укажите ФИО буквами']);
        exit;
    }

    $userId = (int)$modx->user->get('id');
    // Keep the check and creation serialized for simultaneous submissions by this account.
    $createLock = @fopen(MODX_CORE_PATH . 'cache/report-create-' . $userId . '.lock', 'c');
    if (!$createLock || !flock($createLock, LOCK_EX)) {
        echo json_encode(['success' => false, 'message' => 'Не удалось проверить объявление. Попробуйте ещё раз.']);
        exit;
    }
    register_shutdown_function(static function () use ($createLock) {
        fclose($createLock);
    });

    $existingReports = $modx->getCollection('modResource', [
        'createdby' => $userId,
        'deleted' => 0,
        'template' => 2,
        'isfolder' => 0
    ]);
    $nameTv = $modx->getObject('modTemplateVar', ['name' => 'full_name']);
    foreach ($existingReports as $existingReport) {
        $savedName = $nameTv ? $nameTv->getValue($existingReport->get('id')) : '';
        if ($normalizeName($savedName ?: $existingReport->get('pagetitle')) === $nameKey) {
            echo json_encode(['success' => false, 'message' => 'У вас уже есть объявление с таким ФИО. Откройте его в разделе «Мои поиски».']);
            exit;
        }
    }

    $isAdmin = $modx->user->isMember('Administrator');
    if (!$isAdmin) {
        $userId = $modx->user->get('id');
        $postLimit = 3;
        $sql = "SELECT `post_limit` FROM `user_attributes` WHERE `internalKey` = {$userId}";
        $result = $modx->query($sql);
        if ($result && $row = $result->fetch(PDO::FETCH_ASSOC)) {
            $postLimit = (int)$row['post_limit'];
            if ($postLimit <= 0) $postLimit = 3;
        }
        
        $resources = $modx->getCollection('modResource', array(
            'createdby' => $userId,
            'deleted' => 0,
            'published' => 1,
            'template:!=' => 1
        ));
        
        $activeCount = 0;
        $tvStatus = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
        if ($tvStatus) {
            foreach ($resources as $resource) {
                $val = $tvStatus->getValue($resource->get('id'));
                if ($val == 'moderation' || $val == 'searching' || $val == 'rejected') {
                    $activeCount++;
                }
            }
        }
        
        if ($activeCount >= $postLimit) {
            echo json_encode(array(
                'success' => false, 
                'message' => 'Вы превысили лимит активных заявок (' . $postLimit . '). Найденные заявки не учитываются. Обратитесь к администратору.'
            ));
            exit;
        }
    }
    
    if ($type == 'svo') {
        $parentId = 5;
    } elseif ($type == 'children') {
        $parentId = 6;
    } elseif ($type == 'civilian') {
        $parentId = 25;
    } else {
        echo json_encode(array('success' => false, 'message' => 'Неверная категория'));
        exit;
    }
    
    $parentResource = $modx->getObject('modResource', $parentId);
    if (!$parentResource) {
        echo json_encode(array('success' => false, 'message' => "Родительская категория ID={$parentId} не найдена"));
        exit;
    }
    
    $yearMonth = date('Y_m');
    $folderTitle = $yearMonth;
    $folderAlias = $yearMonth;
    
    $existingFolder = $modx->getObject('modResource', array(
        'parent' => $parentId,
        'alias' => $folderAlias
    ));
    
    if (!$existingFolder) {
        $existingFolder = $modx->getObject('modResource', array(
            'parent' => $parentId,
            'pagetitle' => $folderTitle
        ));
    }
    
    if (!$existingFolder) {
        $folder = $modx->newObject('modResource');
        $folder->set('pagetitle', $folderTitle);
        $folder->set('longtitle', $folderTitle);
        $folder->set('alias', $folderAlias);
        $folder->set('parent', $parentId);
        $folder->set('template', 1);
        $folder->set('published', 1);
        $folder->set('hidemenu', 1);
        $folder->set('class_key', 'modDocument');
        $folder->set('content_type', 1);
        $folder->set('createdby', $modx->user->get('id'));
        $folder->set('createdon', date('Y-m-d H:i:s'));
        
        if (!$folder->save()) {
            echo json_encode(array('success' => false, 'message' => 'Ошибка создания каталога'));
            exit;
        }
        $currentParentId = $folder->get('id');
    } else {
        $currentParentId = $existingFolder->get('id');
    }
    
    $baseAlias = makeAlias($full_name);
    $alias = $baseAlias . '-' . time();
    
    $counter = 1;
    $originalAlias = $alias;
    while ($modx->getObject('modResource', array('alias' => $alias, 'parent' => $currentParentId))) {
        $alias = $originalAlias . '-' . $counter;
        $counter++;
    }
    
    $resource = $modx->newObject('modResource');
    $resource->set('pagetitle', $full_name);
    $resource->set('longtitle', $full_name);
    $resource->set('alias', $alias);
    $resource->set('parent', $currentParentId);
    $resource->set('template', 2);
    $resource->set('published', 1);
    $resource->set('hidemenu', 0);
    $resource->set('searchable', 1);
    $resource->set('class_key', 'modDocument');
    $resource->set('content_type', 1);
    $resource->set('createdby', $modx->user->get('id'));
    $resource->set('createdon', date('Y-m-d H:i:s'));
    $resource->set('publishedon', date('Y-m-d H:i:s'));
    
    if (!$resource->save()) {
        echo json_encode(array('success' => false, 'message' => 'Ошибка создания ресурса'));
        exit;
    }
    
    $resourceId = $resource->get('id');
    
    $newAlias = makeAlias($full_name) . '-' . $resourceId;
    $resource->set('alias', $newAlias);
    $resource->save();
    
    $tvValues = array(
        'full_name' => $full_name,
        'birth_date' => $birth_date,
        'missing_date' => $missing_date,
        'city' => $city,
        'location' => $location,
        'coordinates' => $coordinates,
        'features' => $features,
        'special_features' => $special_features,
        'clothing' => $clothing,
        'citizenship' => $citizenship,
        'description_full' => $description_full,
        'search_status' => 'moderation'
    );
    
    if ($type == 'svo') {
        $tvValues['svo_combat_mission'] = isset($_POST['svo_combat_mission']) ? (int)$_POST['svo_combat_mission'] : 0;
        $tvValues['svo_mission_date'] = isset($_POST['svo_mission_date']) ? $_POST['svo_mission_date'] : '';
        $tvValues['military_unit'] = isset($_POST['military_unit']) ? $_POST['military_unit'] : '';
        $tvValues['call_sign'] = isset($_POST['call_sign']) ? $_POST['call_sign'] : '';
        $tvValues['last_contact_date'] = isset($_POST['last_contact_date']) ? $_POST['last_contact_date'] : '';
        $tvValues['missing_since_date'] = isset($_POST['missing_since_date']) ? $_POST['missing_since_date'] : '';
        $tvValues['troop_type'] = isset($_POST['troop_type']) ? $_POST['troop_type'] : '';
        $tvValues['direction'] = isset($_POST['direction']) ? $_POST['direction'] : '';
    }
    
    foreach ($tvValues as $tvName => $tvValue) {
        $tv = $modx->getObject('modTemplateVar', array('name' => $tvName));
        if ($tv) {
            $tv->setValue($resourceId, $tvValue);
            $tv->save();
        }
    }
    
    \Vpoisk\ReportVisibility::afterChange($modx, $resource, true);
    if ($incomingPhotos) {
        try {
            $photos = reportPhotoStore($resourceId, array(), $incomingPhotos);
            reportPhotoSave($modx, $resourceId, $photos);
        } catch (RuntimeException $e) {
            echo json_encode(array('success' => true, 'message' => 'Заявка создана, но фотографии не сохранились: ' . $e->getMessage(), 'id' => $resourceId));
            exit;
        }
    }

    if ($incomingPhotos) $resource->clearCache('web');
    
    echo json_encode(array('success' => true, 'message' => 'Заявка успешно создана', 'id' => $resourceId));
    exit;
}

// ========== НЕИЗВЕСТНОЕ ДЕЙСТВИЕ ==========
echo json_encode(array('success' => false, 'message' => 'Неизвестное действие'));
exit;