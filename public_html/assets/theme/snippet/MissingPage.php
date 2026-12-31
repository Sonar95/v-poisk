<?php
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';
// Сниппет MissingPage - выводит карточку пропавшего с проверкой статуса

// Получаем ID ресурса из MODX
$resourceId = $modx->resource ? $modx->resource->get('id') : 0;

if (!$resourceId) {
    $resourceId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
}

if (!$resourceId) {
    $uri = $_SERVER['REQUEST_URI'];
    if (preg_match('/\/(\d+)-/', $uri, $matches)) {
        $resourceId = (int)$matches[1];
    }
}

if (!$resourceId) {
    return '<div class="error" style="text-align:center;padding:60px 20px;">
        <i class="fas fa-exclamation-triangle" style="font-size:48px;color:#e74c3c;"></i>
        <h2 style="color:#e74c3c;margin-top:15px;">Ресурс не найден</h2>
        <p style="color:#666;margin-top:10px;">Запрашиваемая страница не существует.</p>
        <a href="/" class="btn btn-primary" style="display:inline-block;margin-top:20px;">На главную</a>
    </div>';
}

$resource = $modx->getObject('modResource', $resourceId);
if (!$resource) {
    return '<div class="error" style="text-align:center;padding:60px 20px;">
        <i class="fas fa-exclamation-triangle" style="font-size:48px;color:#e74c3c;"></i>
        <h2 style="color:#e74c3c;margin-top:15px;">Ресурс не найден</h2>
        <p style="color:#666;margin-top:10px;">Запрашиваемая страница не существует.</p>
        <a href="/" class="btn btn-primary" style="display:inline-block;margin-top:20px;">На главную</a>
    </div>';
}

// Получаем статус
$tvStatus = $modx->getObject('modTemplateVar', array('name' => 'search_status'));
$status = 'moderation';
if ($tvStatus) {
    $statusValue = $tvStatus->getValue($resourceId);
    if (!empty($statusValue)) {
        $status = $statusValue;
    }
}

// Определяем, показывать ли данные
$showData = \Vpoisk\ReportVisibility::isReport($resource)
    && \Vpoisk\ReportVisibility::isPublic($status, $resource->get('published'), $resource->get('deleted'));
if (!$showData) \Vpoisk\ReportVisibility::deny();

// Определяем категорию
$parentId = $resource->get('parent');
$category = '';
$categoryName = '';
$categoryIcon = '';

if ($parentId == 5) {
    $category = 'svo';
    $categoryName = 'СВО';
    $categoryIcon = 'fa-shield-alt';
} elseif ($parentId == 6) {
    $category = 'children';
    $categoryName = 'Дети';
    $categoryIcon = 'fa-child';
} elseif ($parentId == 25) {
    $category = 'civilian';
    $categoryName = 'Гражданские';
    $categoryIcon = 'fa-user';
} else {
    $parent = $modx->getObject('modResource', $parentId);
    if ($parent) {
        $grandParentId = $parent->get('parent');
        if ($grandParentId == 5) {
            $category = 'svo';
            $categoryName = 'СВО';
            $categoryIcon = 'fa-shield-alt';
        } elseif ($grandParentId == 6) {
            $category = 'children';
            $categoryName = 'Дети';
            $categoryIcon = 'fa-child';
        } elseif ($grandParentId == 25) {
            $category = 'civilian';
            $categoryName = 'Гражданские';
            $categoryIcon = 'fa-user';
        }
    }
}

// Получаем TV параметры
$tvNames = array(
    'full_name', 'birth_date', 'missing_date', 'city', 'location', 
    'coordinates', 'features', 'special_features', 'clothing', 
    'citizenship', 'description_full', 'photo',
    'svo_combat_mission', 'svo_mission_date', 'military_unit', 
    'call_sign', 'last_contact_date', 'missing_since_date', 
    'troop_type', 'direction'
);

$tvValues = array();
foreach ($tvNames as $name) {
    $tv = $modx->getObject('modTemplateVar', array('name' => $name));
    if ($tv) {
        $tvValues[$name] = $tv->getValue($resourceId);
    } else {
        $tvValues[$name] = '';
    }
}

// Статус
$statusLabels = array(
    'moderation' => 'На модерации',
    'rejected' => 'Отклонено',
    'searching' => 'В поиске',
    'found' => 'Найден',
    'closed' => 'Закрыта'
);
$statusText = isset($statusLabels[$status]) ? $statusLabels[$status] : $status;

// Форматирование дат
function formatDate($date) {
    if (empty($date)) return '';
    $timestamp = strtotime($date);
    if ($timestamp === false) return '';
    return date('d.m.Y', $timestamp);
}

// Функция для скрытия данных
function maskData($value, $showData) {
    if (!$showData) {
        return '<span style="color: #999; font-style: italic;">Скрыто до публикации</span>';
    }
    return $value;
}

// Подготовка данных
$fullname = $showData ? htmlspecialchars($tvValues['full_name'] ?: $resource->get('pagetitle')) : 'Данные скрыты';

// Фото: первое остаётся главным, остальные доступны в галерее.
require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';
$photoUrls = array();
if ($showData) {
    foreach (reportPhotoList($resourceId, $tvValues['photo'], $modx) as $photoPath) {
        $photoUrls[] = reportPhotoUrl($photoPath);
    }
    if (!$photoUrls) $photoUrls[] = MODX_BASE_URL . 'assets/images/no-photo.webp';
}

// Координаты
$coordinates = $tvValues['coordinates'];
$hasCoordinates = !empty($coordinates) && $showData;
$coordinatesArray = array(55.751574, 37.573856);

if ($hasCoordinates) {
    $coords = explode(',', $coordinates);
    if (count($coords) == 2 && is_numeric(trim($coords[0])) && is_numeric(trim($coords[1]))) {
        $coordinatesArray = array((float)trim($coords[0]), (float)trim($coords[1]));
    }
}

// Форматируем данные
$birthDate = maskData(formatDate($tvValues['birth_date']), $showData);
$missingDate = maskData(formatDate($tvValues['missing_date']), $showData);
$missingSinceDate = maskData(formatDate($tvValues['missing_since_date']), $showData);
$lastContactDate = maskData(formatDate($tvValues['last_contact_date']), $showData);
$city = maskData(htmlspecialchars($tvValues['city']), $showData);
$location = maskData(htmlspecialchars($tvValues['location']), $showData);
$coordinatesText = maskData(htmlspecialchars($tvValues['coordinates']), $showData);
$features = $showData ? nl2br(htmlspecialchars($tvValues['features'])) : '<span style="color: #999; font-style: italic;">Скрыто до публикации</span>';
$specialFeatures = $showData ? nl2br(htmlspecialchars($tvValues['special_features'])) : '<span style="color: #999; font-style: italic;">Скрыто до публикации</span>';
$clothing = $showData ? nl2br(htmlspecialchars($tvValues['clothing'])) : '<span style="color: #999; font-style: italic;">Скрыто до публикации</span>';
$citizenship = maskData(htmlspecialchars($tvValues['citizenship']), $showData);
$description = $showData ? nl2br(htmlspecialchars($tvValues['description_full'])) : '<span style="color: #999; font-style: italic;">Описание будет доступно после публикации</span>';
$hasDescription = !empty($tvValues['description_full']) && $showData;
$svoCombatMission = (int)$tvValues['svo_combat_mission'];
$svoMissionDate = maskData(formatDate($tvValues['svo_mission_date']), $showData);
$militaryUnit = maskData(htmlspecialchars($tvValues['military_unit']), $showData);
$callSign = maskData(htmlspecialchars($tvValues['call_sign']), $showData);
$troopType = maskData(htmlspecialchars($tvValues['troop_type']), $showData);
$direction = maskData(htmlspecialchars($tvValues['direction']), $showData);

// Начинаем формировать HTML
$output = '<main class="container">
    <div class="page-container">
        <div class="card-detail">
            <!-- Шапка -->
            <header class="card-detail-header">
                <div class="card-detail-header__toolbar">
                    <a href="' . $modx->makeUrl(119) . '" class="card-detail-header__back"><i class="fas fa-arrow-left" aria-hidden="true"></i><span>Все объявления</span></a>
                    <span class="card-detail-header__number">Ориентировка № ' . (int)$resourceId . '</span>
                </div>
                <div class="card-detail-header__content">
                    <div class="card-detail-header__main">';
if ($categoryName !== '') {
    $output .= '<div class="card-detail-header__category"><i class="fas ' . $categoryIcon . '" aria-hidden="true"></i><span>' . $categoryName . '</span></div>';
}
$output .= '
                        <h1>' . $fullname . '</h1>
                    </div>
                    <div class="card-detail-header__state">
                        <span class="card-detail-header__label">Статус поиска</span>
                        <span class="card-detail-header__status status-' . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') . '</span>';
if (!$showData) {
    $output .= '<span class="card-detail-header__notice"><i class="fas fa-eye-slash" aria-hidden="true"></i> Данные скрыты</span>';
}
$output .= '
                    </div>
                </div>
            </header>

            <!-- Тело -->
            <div class="card-detail-body">
                <!-- Левая колонка: Фото + Карта -->
                <div class="card-detail-photo">';

// Фото
if ($showData) {
    if ($photoUrls) {
        $firstPhoto = htmlspecialchars($photoUrls[0], ENT_QUOTES, 'UTF-8');
        $output .= '<div class="detail-gallery"><div class="detail-gallery__stage">';
        $output .= '<img class="detail-gallery__backdrop" src="' . $firstPhoto . '" alt="" aria-hidden="true" loading="eager">';
        $output .= '<button type="button" class="detail-gallery__open" aria-label="Открыть фото: ' . $fullname . '"><img class="detail-gallery__main" src="' . $firstPhoto . '" alt="' . $fullname . '" loading="eager"></button>';
        $output .= '<span class="detail-gallery__zoom-hint" aria-hidden="true"><i class="fas fa-expand"></i> Увеличить</span>';
        if (count($photoUrls) > 1) {
            $output .= '<button type="button" class="detail-gallery__arrow detail-gallery__arrow--prev" data-detail-prev aria-label="Предыдущее фото"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>';
            $output .= '<button type="button" class="detail-gallery__arrow detail-gallery__arrow--next" data-detail-next aria-label="Следующее фото"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>';
            $output .= '<span class="detail-gallery__count">1 / ' . count($photoUrls) . '</span>';
        }
        $output .= '</div>';
        if (count($photoUrls) > 1) {
            $output .= '<div class="detail-gallery__thumbs" aria-label="Фотографии заявки">';
            foreach ($photoUrls as $photoIndex => $url) {
                $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
                $output .= '<button type="button" class="detail-gallery__thumb" data-detail-photo="' . $safeUrl . '" aria-label="Показать фото ' . ($photoIndex + 1) . '"' . ($photoIndex === 0 ? ' aria-current="true"' : '') . '><img src="' . $safeUrl . '" alt="' . $fullname . ', фото ' . ($photoIndex + 1) . '" loading="lazy"></button>';
            }
            $output .= '</div>';
        }
        $output .= '</div>';
    }

    // Карта
    if ($category != 'svo' && $hasCoordinates) {
        $output .= '
                    <div style="margin-top: 20px;">
                        <h4 style="color: #023E8A; margin-bottom: 10px;">
                            <i class="fas fa-map-marker-alt" style="color: #FF6D00;"></i> 
                            Место пропажи на карте
                            <span style="font-size: 13px; color: #666; font-weight: normal; margin-left: 10px;">
                                (' . $coordinatesText . ')
                            </span>
                        </h4>
                        <div id="detailMap" data-latitude="' . $coordinatesArray[0] . '" data-longitude="' . $coordinatesArray[1] . '" data-person="' . $fullname . '" style="height: 300px; border-radius: 12px; border: 1px solid #ddd;"></div>
                    </div>';
    } else {
        $output .= '
                    <div style="margin-top: 20px;">
                        <h4 style="color: #023E8A; margin-bottom: 10px;">
                            <i class="fas fa-map-marker-alt" style="color: #FF6D00;"></i> 
                            Место пропажи
                        </h4>
                        <div style="padding: 20px; background: #f8f9fa; border-radius: 12px; text-align: center; border: 1px solid #ddd;">
                            <i class="fas fa-map-pin" style="font-size: 32px; color: #ccc;"></i>
                            <p style="color: #999; margin-top: 10px;">Координаты не указаны</p>
                        </div>
                    </div>';
    }
} else {
    // Заглушка для скрытых данных
    $output .= '
                    <div style="width: 100%; height: 300px; background: #f8f9fa; border-radius: 16px; display: flex; align-items: center; justify-content: center; flex-direction: column; border: 2px dashed #ddd;">
                        <i class="fas fa-lock" style="font-size: 64px; color: #ccc;"></i>
                        <p style="color: #999; margin-top: 15px; font-size: 18px;">Фото скрыто</p>
                        <p style="color: #bbb; font-size: 14px;">Доступно после публикации</p>
                    </div>
                    
                    <div style="margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 12px; text-align: center; border: 1px dashed #ddd;">
                        <i class="fas fa-map-marker-alt" style="font-size: 32px; color: #ccc;"></i>
                        <p style="color: #999; margin-top: 10px;">Карта будет доступна после публикации</p>
                    </div>';
}

$output .= '
                </div>
                
                <!-- Правая колонка: Информация -->
                <div class="card-detail-info">
                    <!-- Основная информация -->
                    <div class="info-group">
                        <h3><i class="fas fa-user"></i> Основная информация</h3>
                        <div class="info-item">
                            <span class="info-label">ФИО:</span>
                            <span class="info-value">' . $fullname . '</span>
                        </div>';

if (!empty($callSign) && $showData) {
    $output .= '
                        <div class="info-item">
                            <span class="info-label">Позывной:</span>
                            <span class="info-value">' . $callSign . '</span>
                        </div>';
}

$output .= '
                        <div class="info-item">
                            <span class="info-label">Дата рождения:</span>
                            <span class="info-value">' . $birthDate . '</span>
                        </div>';

if (!empty($citizenship) && $showData) {
    $output .= '
                        <div class="info-item">
                            <span class="info-label">Гражданство:</span>
                            <span class="info-value">' . $citizenship . '</span>
                        </div>';
}

$output .= '
                    </div>
                    
                    <!-- Данные о пропаже -->';

if ($showData) {
    $output .= '
                    <div class="info-group">
                        <h3><i class="fas fa-search"></i> Данные о пропаже</h3>';
    
    if (!empty($missingDate)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Дата пропажи:</span>
                            <span class="info-value">' . $missingDate . '</span>
                        </div>';
    }
    
    if (!empty($missingSinceDate)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Без вести пропавший с:</span>
                            <span class="info-value">' . $missingSinceDate . '</span>
                        </div>';
    }
    
    if (!empty($lastContactDate)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Дата последней связи:</span>
                            <span class="info-value">' . $lastContactDate . '</span>
                        </div>';
    }
    
    if (!empty($city)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Город:</span>
                            <span class="info-value">' . $city . '</span>
                        </div>';
    }
    
    if (!empty($direction)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Направление:</span>
                            <span class="info-value">' . $direction . '</span>
                        </div>';
    }
    
    $output .= '
                    </div>';
} else {
    $output .= '
                    <div class="info-group" style="opacity: 0.6;">
                        <h3><i class="fas fa-search"></i> Данные о пропаже</h3>
                        <div class="info-item">
                            <span class="info-label">Статус:</span>
                            <span class="info-value" style="color: #999;">Данные скрыты до публикации</span>
                        </div>
                    </div>';
}

// Внешность
$output .= '
                    <!-- Внешность -->';

if ($showData) {
    $output .= '
                    <div class="info-group">
                        <h3><i class="fas fa-user-tag"></i> Внешность</h3>';
    
    if (!empty($features)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Приметы:</span>
                            <span class="info-value">' . $features . '</span>
                        </div>';
    }
    
    if (!empty($specialFeatures)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Особые приметы:</span>
                            <span class="info-value">' . $specialFeatures . '</span>
                        </div>';
    }
    
    if (!empty($clothing)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Был одет:</span>
                            <span class="info-value">' . $clothing . '</span>
                        </div>';
    }
    
    $output .= '
                    </div>';
} else {
    $output .= '
                    <div class="info-group" style="opacity: 0.6;">
                        <h3><i class="fas fa-user-tag"></i> Внешность</h3>
                        <div class="info-item">
                            <span class="info-label">Информация:</span>
                            <span class="info-value" style="color: #999;">Скрыта до публикации</span>
                        </div>
                    </div>';
}

// Военная информация (только для СВО)
if ($category == 'svo' && $showData) {
    $output .= '
                    <!-- Военная информация -->
                    <div class="info-group">
                        <h3><i class="fas fa-shield-alt"></i> Военная информация</h3>';
    
    if (!empty($militaryUnit)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Воинская часть:</span>
                            <span class="info-value">' . $militaryUnit . '</span>
                        </div>';
    }
    
    if (!empty($troopType)) {
        $output .= '
                        <div class="info-item">
                            <span class="info-label">Род войск:</span>
                            <span class="info-value">' . $troopType . '</span>
                        </div>';
    }
    
    $output .= '
                    </div>';
}

// Описание
$output .= '
                    <!-- Описание -->';

if ($showData && $hasDescription) {
    $output .= '
                    <div class="info-group">
                        <h3><i class="fas fa-align-left"></i> Описание обстоятельств</h3>
                        <p style="line-height: 1.6; color: #333;">' . $description . '</p>
                    </div>';
} elseif (!$showData) {
    $output .= '
                    <div class="info-group" style="opacity: 0.6;">
                        <h3><i class="fas fa-align-left"></i> Описание обстоятельств</h3>
                        <p style="color: #999; font-style: italic;">Описание будет доступно после публикации</p>
                    </div>';
}

$output .= '
                </div>
            </div>
        </div>
    </div>
</main>';

return $output;