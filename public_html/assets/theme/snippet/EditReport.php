<?php
// Сниппет EditReport - полная версия с картой и всеми полями

// Проверяем авторизацию
if (!$modx->user || !$modx->user->isAuthenticated($modx->context->key)) {
    return '<div style="padding: 40px; text-align: center; background: white; border-radius: 28px;">
        <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: #e74c3c;"></i>
        <h2 style="color: #e74c3c; margin-top: 15px;">Не авторизован</h2>
        <p style="color: #666; margin-top: 10px;">Пожалуйста, войдите в систему для редактирования заявки.</p>
        <a href="/index.php?id=2" class="btn btn-primary" style="display: inline-block; margin-top: 20px; padding: 12px 28px; background: #FF6D00; color: white; border-radius: 50px; text-decoration: none;">Войти</a>
    </div>';
}

$reportId = isset($_GET['report_id']) ? (int)$_GET['report_id'] : 0;

if (!$reportId) {
    return '<div class="error">Заявка не найдена</div>';
}

$resource = $modx->getObject('modResource', $reportId);
if (!$resource) {
    return '<div class="error">Заявка не найдена</div>';
}

// Проверяем права
$isAdmin = $modx->user->isMember('Administrator');
$returnTab = $isAdmin && (!isset($_GET['return_tab']) || $_GET['return_tab'] !== 'objects') ? 'admin' : 'objects';
$isAuthor = ($resource->get('createdby') == $modx->user->get('id'));

if (!$isAdmin && !$isAuthor) {
    return '<div style="padding: 40px; text-align: center; background: white; border-radius: 28px;">
        <i class="fas fa-lock" style="font-size: 48px; color: #e74c3c;"></i>
        <h2 style="color: #e74c3c; margin-top: 15px;">Доступ запрещен</h2>
        <p style="color: #666; margin-top: 10px;">Вы не являетесь автором этой заявки.</p>
    </div>';
}

// Определяем категорию
$parentId = $resource->get('parent');
$category = '';
if ($parentId == 5) {
    $category = 'svo';
} elseif ($parentId == 6) {
    $category = 'children';
} elseif ($parentId == 25) {
    $category = 'civilian';
} else {
    $parent = $modx->getObject('modResource', $parentId);
    if ($parent) {
        $grandParentId = $parent->get('parent');
        if ($grandParentId == 5) $category = 'svo';
        elseif ($grandParentId == 6) $category = 'children';
        elseif ($grandParentId == 25) $category = 'civilian';
    }
}

// Получаем TV параметры
$tvFullName = $modx->getObject('modTemplateVar', array('name' => 'full_name'));
$fullNameValue = $tvFullName ? $tvFullName->getValue($reportId) : '';

$tvBirthDate = $modx->getObject('modTemplateVar', array('name' => 'birth_date'));
$birthDateValue = $tvBirthDate ? $tvBirthDate->getValue($reportId) : '';

$tvMissingDate = $modx->getObject('modTemplateVar', array('name' => 'missing_date'));
$missingDateValue = $tvMissingDate ? $tvMissingDate->getValue($reportId) : '';

$tvCity = $modx->getObject('modTemplateVar', array('name' => 'city'));
$cityValue = $tvCity ? $tvCity->getValue($reportId) : '';

$tvLocation = $modx->getObject('modTemplateVar', array('name' => 'location'));
$locationValue = $tvLocation ? $tvLocation->getValue($reportId) : '';

$tvCoordinates = $modx->getObject('modTemplateVar', array('name' => 'coordinates'));
$coordinatesValue = $tvCoordinates ? $tvCoordinates->getValue($reportId) : '';

$tvFeatures = $modx->getObject('modTemplateVar', array('name' => 'features'));
$featuresValue = $tvFeatures ? $tvFeatures->getValue($reportId) : '';

$tvSpecialFeatures = $modx->getObject('modTemplateVar', array('name' => 'special_features'));
$specialFeaturesValue = $tvSpecialFeatures ? $tvSpecialFeatures->getValue($reportId) : '';

// Только для гражданских/детей
$tvClothing = $modx->getObject('modTemplateVar', array('name' => 'clothing'));
$clothingValue = $tvClothing ? $tvClothing->getValue($reportId) : '';

$tvCitizenship = $modx->getObject('modTemplateVar', array('name' => 'citizenship'));
$citizenshipValue = $tvCitizenship ? $tvCitizenship->getValue($reportId) : '';

$tvDescription = $modx->getObject('modTemplateVar', array('name' => 'description_full'));
$descriptionValue = $tvDescription ? $tvDescription->getValue($reportId) : '';

$tvPhoto = $modx->getObject('modTemplateVar', array('name' => 'photo'));
$photoValue = $tvPhoto ? $tvPhoto->getValue($reportId) : '';
require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';
$photoValues = reportPhotoList($reportId, $photoValue, $modx);

// Специфичные поля для СВО
$tvSvoCombatMission = $modx->getObject('modTemplateVar', array('name' => 'svo_combat_mission'));
$svoCombatMissionValue = $tvSvoCombatMission ? (int)$tvSvoCombatMission->getValue($reportId) : 0;

$tvSvoMissionDate = $modx->getObject('modTemplateVar', array('name' => 'svo_mission_date'));
$svoMissionDateValue = $tvSvoMissionDate ? $tvSvoMissionDate->getValue($reportId) : '';

$tvMilitaryUnit = $modx->getObject('modTemplateVar', array('name' => 'military_unit'));
$militaryUnitValue = $tvMilitaryUnit ? $tvMilitaryUnit->getValue($reportId) : '';

$tvCallSign = $modx->getObject('modTemplateVar', array('name' => 'call_sign'));
$callSignValue = $tvCallSign ? $tvCallSign->getValue($reportId) : '';

$tvLastContactDate = $modx->getObject('modTemplateVar', array('name' => 'last_contact_date'));
$lastContactDateValue = $tvLastContactDate ? $tvLastContactDate->getValue($reportId) : '';

$tvMissingSinceDate = $modx->getObject('modTemplateVar', array('name' => 'missing_since_date'));
$missingSinceDateValue = $tvMissingSinceDate ? $tvMissingSinceDate->getValue($reportId) : '';

$tvTroopType = $modx->getObject('modTemplateVar', array('name' => 'troop_type'));
$troopTypeValue = $tvTroopType ? $tvTroopType->getValue($reportId) : '';

$tvDirection = $modx->getObject('modTemplateVar', array('name' => 'direction'));
$directionValue = $tvDirection ? $tvDirection->getValue($reportId) : '';

require_once MODX_ASSETS_PATH . 'theme/snippet/MissingDirections.php';
$directionChoices = getMissingDirections($modx);
$directionOptions = '<option value="">-- Выберите направление --</option>';
if ($directionValue !== '' && !in_array($directionValue, $directionChoices, true)) {
    $escapedDirection = htmlspecialchars($directionValue, ENT_QUOTES, 'UTF-8');
    $directionOptions .= '<option value="' . $escapedDirection . '" selected>' . $escapedDirection . ' (ранее)</option>';
}
foreach ($directionChoices as $directionChoice) {
    $escapedChoice = htmlspecialchars($directionChoice, ENT_QUOTES, 'UTF-8');
    $directionOptions .= '<option value="' . $escapedChoice . '"' . ($directionValue === $directionChoice ? ' selected' : '') . '>' . $escapedChoice . '</option>';
}

// Формируем HTML
$output = '
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Редактирование заявки</title>
    <script src="/assets/theme/js/yandex-maps.js?v=20261214.lazy1" data-api-url="https://api-maps.yandex.ru/2.1/?apikey=' . rawurlencode($modx->getOption('yandex_map_api_key', null, '')) . '&amp;lang=ru_RU&amp;load=package.standard" defer></script>
    <link rel="stylesheet" href="/assets/theme/vendor/fontawesome-6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="/assets/theme/css/report-photos.css?v=1.1">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: linear-gradient(135deg, #f5f7fa 0%, #eef2f7 100%); font-family: "Segoe UI", Roboto, sans-serif; padding: 40px 20px; }
        .container { max-width: 800px; margin: 0 auto; }
        .form-card { background: white; border-radius: 28px; padding: 30px; box-shadow: 0 20px 35px -12px rgba(0,0,0,0.15); }
        .form-card h1 { color: #023E8A; margin-bottom: 25px; display: flex; align-items: center; gap: 10px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #333; }
        .form-group input, .form-group textarea, .form-group select { width: 100%; padding: 12px 16px; border: 1px solid #ddd; border-radius: 12px; font-size: 16px; font-family: inherit; }
        .form-group input:focus, .form-group textarea:focus { outline: none; border-color: #FF6D00; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        #editMap { height: 300px; border-radius: 12px; border: 1px solid #ddd; }
        .btn { padding: 12px 28px; border: none; border-radius: 50px; font-weight: 600; cursor: pointer; transition: 0.2s; font-size: 16px; }
        .btn-primary { background: #FF6D00; color: white; }
        .btn-primary:hover { background: #FF9E00; transform: translateY(-2px); }
        .btn-secondary { background: #eef2f8; color: #023E8A; }
        .btn-secondary:hover { background: #ddd; }
        .form-message { margin-top: 15px; padding: 10px; border-radius: 10px; text-align: center; }
        .form-message.success { background: #d4edda; color: #155724; }
        .form-message.error { background: #f8d7da; color: #721c24; }
        .photo-preview { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 10px; }
        .photo-preview__item { width: 130px; margin: 0 !important; font-size: 12px; }
        .photo-preview img { width: 130px; height: 110px; object-fit: cover; border-radius: 10px; border: 1px solid #ddd; }
        .photo-preview__item span { display: flex; align-items: center; gap: 5px; margin-top: 5px; }
        .photo-preview__item input[type="checkbox"] { width: auto; padding: 0; }

        .buttons { display: flex; gap: 15px; margin-top: 20px; flex-wrap: wrap; }
        .category-badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 14px; font-weight: 600; margin-bottom: 15px; }
        .category-svo { background: #e74c3c; color: white; }
        .category-children { background: #27ae60; color: white; }
        .category-civilian { background: #3498db; color: white; }
        .char-counter { display: block; text-align: right; font-size: 12px; color: #999; margin-top: 5px; }
        .char-counter.warning { color: #e74c3c; }
        .char-counter .count { font-weight: 600; }
        .checkbox-custom { display: flex; align-items: center; gap: 12px; cursor: pointer; font-weight: 500; color: #333; padding: 8px 0; position: relative; padding-left: 35px; user-select: none; }
        .checkbox-custom input[type="checkbox"] { position: absolute; opacity: 0; width: 0; height: 0; }
        .checkmark { position: absolute; left: 0; top: 50%; transform: translateY(-50%); width: 24px; height: 24px; background: #fff; border: 2px solid #ddd; border-radius: 6px; transition: 0.2s; }
        .checkbox-custom:hover input ~ .checkmark { border-color: #FF6D00; }
        .checkbox-custom input:checked ~ .checkmark { background: #FF6D00; border-color: #FF6D00; }
        .checkmark:after { content: ""; position: absolute; display: none; left: 8px; top: 4px; width: 6px; height: 12px; border: solid white; border-width: 0 2px 2px 0; transform: rotate(45deg); }
        .checkbox-custom input:checked ~ .checkmark:after { display: block; }
        @media (max-width: 640px) { .form-row { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="container">
    <div class="form-card">
        <h1><i class="fas fa-edit"></i> Редактирование заявки</h1>
        
        <span class="category-badge category-' . $category . '">' . ($category == 'svo' ? 'СВО' : ($category == 'children' ? 'Дети' : 'Гражданские')) . '</span>
        
        <form id="editForm" enctype="multipart/form-data" action="/assets/handlers/update_report.php" method="POST" data-return-tab="' . $returnTab . '">
            <input type="hidden" name="id" value="' . $reportId . '">
            <input type="hidden" name="action" value="update_report">
            <input type="hidden" name="category" value="' . $category . '">
            
            <div class="form-row">
                <div class="form-group">
                    <label>ФИО *</label>
                    <input type="text" name="full_name" value="' . htmlspecialchars($fullNameValue) . '" required maxlength="200">
                    <span class="char-counter"><span class="count">' . mb_strlen($fullNameValue) . '</span>/200</span>
                </div>
                <div class="form-group">
                    <label>Дата рождения</label>
                    <input type="date" name="birth_date" value="' . $birthDateValue . '">
                </div>
            </div>';

// ===== СПЕЦИФИЧНЫЕ ПОЛЯ ДЛЯ СВО =====
if ($category == 'svo') {
    $output .= '
            <input type="hidden" name="svo_combat_mission" value="' . $svoCombatMissionValue . '">
            <input type="hidden" name="svo_mission_date" value="' . htmlspecialchars($svoMissionDateValue) . '">
            <div class="form-row">
                <div class="form-group">
                    <label>Воинская часть</label>
                    <input type="text" name="military_unit" value="' . htmlspecialchars($militaryUnitValue) . '" maxlength="200">
                    <span class="char-counter"><span class="count">' . mb_strlen($militaryUnitValue) . '</span>/200</span>
                </div>
                <div class="form-group">
                    <label>Позывной</label>
                    <input type="text" name="call_sign" value="' . htmlspecialchars($callSignValue) . '" maxlength="200">
                    <span class="char-counter"><span class="count">' . mb_strlen($callSignValue) . '</span>/200</span>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Дата последней связи</label>
                    <input type="date" name="last_contact_date" value="' . $lastContactDateValue . '">
                </div>
                <div class="form-group">
                    <label>Без вести пропавший с</label>
                    <input type="date" name="missing_since_date" value="' . $missingSinceDateValue . '">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Род войск</label>
                    <input type="text" name="troop_type" value="' . htmlspecialchars($troopTypeValue) . '" maxlength="200">
                    <span class="char-counter"><span class="count">' . mb_strlen($troopTypeValue) . '</span>/200</span>
                </div>
                <div class="form-group">
                    <label>Направление пропажи</label>
                    <select name="direction">' . $directionOptions . '</select>
                </div>
            </div>';
}

// ===== ПОЛЯ "ДАТА ПРОПАЖИ" И "ГОРОД ПРОПАЖИ" - ТОЛЬКО ДЛЯ ДЕТЕЙ И ГРАЖДАНСКИХ =====
if ($category == 'children' || $category == 'civilian') {
    $output .= '
            <div class="form-row">
                <div class="form-group">
                    <label>Дата пропажи *</label>
                    <input type="date" name="missing_date" value="' . $missingDateValue . '" required>
                </div>
                <div class="form-group">
                    <label>Город пропажи *</label>
                    <input type="text" name="city" value="' . htmlspecialchars($cityValue) . '" maxlength="200" required>
                    <span class="char-counter"><span class="count">' . mb_strlen($cityValue) . '</span>/200</span>
                </div>
            </div>';
} else {
    // Для СВО - скрытые поля, чтобы не потерять данные
    $output .= '
            <input type="hidden" name="missing_date" value="' . $missingDateValue . '">
            <input type="hidden" name="city" value="' . htmlspecialchars($cityValue) . '">';
}

// Сохраняем старое значение, не показывая поле при редактировании.
$output .= '
            <input type="hidden" name="location" value="' . htmlspecialchars($locationValue) . '">';

// ===== КАРТА - ТОЛЬКО ДЛЯ ДЕТЕЙ И ГРАЖДАНСКИХ =====
if ($category == 'children' || $category == 'civilian') {
    $output .= '
            <div class="form-group">
                <label>Место пропажи на карте</label>
                <div id="editMap"></div>
                <div style="display: flex; gap: 10px; margin-top: 10px;">
                    <input type="text" id="edit_coordinates" name="coordinates" value="' . htmlspecialchars($coordinatesValue) . '" placeholder="Нажмите на карту, чтобы выбрать место" readonly style="flex: 1; padding: 10px; border: 1px solid #ddd; border-radius: 8px;">
                    <button type="button" id="clearCoordinates" class="btn btn-secondary" style="padding: 10px 16px; white-space: nowrap;">
                        <i class="fas fa-times"></i> Удалить точку
                    </button>
                </div>
            </div>';
} else {
    // Для СВО - скрытое поле, чтобы не потерять данные при обновлении
    $output .= '
            <input type="hidden" name="coordinates" value="' . htmlspecialchars($coordinatesValue) . '">';
}

$output .= '
            <div class="form-row">
                <div class="form-group">
                    <label>Приметы</label>
                    <textarea name="features" rows="3" maxlength="1000">' . htmlspecialchars($featuresValue) . '</textarea>
                    <span class="char-counter"><span class="count">' . mb_strlen($featuresValue) . '</span>/1000</span>
                </div>
                <div class="form-group">
                    <label>Особые приметы</label>
                    <textarea name="special_features" rows="3" maxlength="1000">' . htmlspecialchars($specialFeaturesValue) . '</textarea>
                    <span class="char-counter"><span class="count">' . mb_strlen($specialFeaturesValue) . '</span>/1000</span>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Гражданство</label>
                    <input type="text" name="citizenship" value="' . htmlspecialchars($citizenshipValue) . '" maxlength="200">
                    <span class="char-counter"><span class="count">' . mb_strlen($citizenshipValue) . '</span>/200</span>
                </div>';

// ===== ПОЛЕ "БЫЛ ОДЕТ" - ТОЛЬКО ДЛЯ ДЕТЕЙ И ГРАЖДАНСКИХ =====
if ($category == 'children' || $category == 'civilian') {
    $output .= '
                <div class="form-group">
                    <label>Был одет</label>
                    <textarea name="clothing" rows="2" maxlength="1000">' . htmlspecialchars($clothingValue) . '</textarea>
                    <span class="char-counter"><span class="count">' . mb_strlen($clothingValue) . '</span>/1000</span>
                </div>';
} else {
    // Для СВО - скрытое поле
    $output .= '
                <input type="hidden" name="clothing" value="' . htmlspecialchars($clothingValue) . '">';
}

$output .= '
            </div>
            
            <div class="form-group">
                <label>Описание обстоятельств</label>
                <textarea name="description_full" rows="4" maxlength="1000">' . htmlspecialchars($descriptionValue) . '</textarea>
                <span class="char-counter"><span class="count">' . mb_strlen($descriptionValue) . '</span>/1000</span>
            </div>
            
            <div class="form-group">
                <label for="editPhotos">Фотографии</label>
                <div class="report-photo-editor" id="editPhotoEditor" data-max="12">
                    <input class="rpe-input" id="editPhotos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                    <div class="rpe-drop">
                        <div class="rpe-drop__text"><strong>Перетащите фотографии сюда</strong><span>или добавьте их с устройства</span></div>
                        <button class="rpe-add" type="button">+ Добавить фото</button>
                    </div>
                    <div class="rpe-meta"><span>Меняйте порядок перетаскиванием. Первое фото — главное.</span><span class="rpe-count">0 из 12</span></div>
                    <div class="rpe-list">';

foreach ($photoValues as $photoPath) {
    $photoUrl = htmlspecialchars(reportPhotoUrl($photoPath), ENT_QUOTES, 'UTF-8');
    $safePath = htmlspecialchars($photoPath, ENT_QUOTES, 'UTF-8');
    $output .= '<div data-photo-path="' . $safePath . '" data-photo-url="' . $photoUrl . '"></div>';
}

$output .= '
                    </div>
                </div>
            </div>

            <div class="buttons">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
                <button type="button" class="btn btn-secondary" onclick="returnToReports()"><i class="fas fa-times"></i> Отмена</button>
            </div>
            <div id="editMessage" class="form-message"></div>
        </form>
    </div>
</div>

<script src="/assets/theme/js/report-photos.js?v=1.2"></script>
<script>
var editPhotoEditor = window.ReportPhotoEditor
    ? window.ReportPhotoEditor.init(document.getElementById("editPhotoEditor"), function(message) {
        var box = document.getElementById("editMessage");
        box.className = "form-message error";
        box.textContent = message;
    })
    : null;

// Карта
let editMapInstance, editPlacemark;

function initEditMap() {
    const container = document.getElementById("editMap");
    if (!container) return;
    
    
    let center = [55.751574, 37.573856];
    const coordinatesInput = document.getElementById("edit_coordinates");
    if (!coordinatesInput) return;
    let coordsValue = coordinatesInput.value;
    if (coordsValue) {
        const parts = coordsValue.split(",");
        if (parts.length === 2) {
            center = [parseFloat(parts[0]), parseFloat(parts[1])];
        }
    }
    
    window.loadMapOnView(container, async function () {
        const ymaps = await window.loadYandexMaps();
        container.textContent = "";
        editMapInstance = new ymaps.Map("editMap", {
            center: center,
            zoom: 14,
            controls: ["zoomControl"]
        });
        
        if (coordsValue) {
            const parts = coordsValue.split(",");
            if (parts.length === 2) {
                editPlacemark = new ymaps.Placemark(
                    [parseFloat(parts[0]), parseFloat(parts[1])],
                    {},
                    { preset: "islands#redCircleIcon" }
                );
                editMapInstance.geoObjects.add(editPlacemark);
            }
        }
        
        editMapInstance.events.add("click", function(e) {
            const coords = e.get("coords");
            if (editPlacemark) {
                editMapInstance.geoObjects.remove(editPlacemark);
            }
            editPlacemark = new ymaps.Placemark(coords, {}, { preset: "islands#redCircleIcon" });
            editMapInstance.geoObjects.add(editPlacemark);
            document.getElementById("edit_coordinates").value = coords.join(",");
        });
    });
}

// Удаление точки
const clearCoordinatesButton = document.getElementById("clearCoordinates");
if (clearCoordinatesButton) {
    clearCoordinatesButton.addEventListener("click", function() {
        document.getElementById("edit_coordinates").value = "";
        if (editPlacemark) {
            editMapInstance.geoObjects.remove(editPlacemark);
            editPlacemark = null;
        }
    });
}

// Счетчики символов
function initCharCounters() {
    document.querySelectorAll("input[maxlength], textarea[maxlength]").forEach(function(field) {
        const maxLength = parseInt(field.getAttribute("maxlength"));
        const counter = field.parentNode.querySelector(".char-counter");
        if (!counter) return;
        
        function updateCounter() {
            const length = field.value.length;
            const countSpan = counter.querySelector(".count");
            if (countSpan) {
                countSpan.textContent = length;
            }
            if (length > maxLength * 0.9) {
                counter.classList.add("warning");
            } else {
                counter.classList.remove("warning");
            }
        }
        
        field.addEventListener("input", updateCounter);
        updateCounter();
    });
}

// Запускаем карту и счетчики
document.addEventListener("DOMContentLoaded", function() {
    initEditMap();
    initCharCounters();
});

function returnToReports() {
    const returnTab = document.getElementById("editForm").dataset.returnTab || "objects";
    localStorage.setItem("activeTab", returnTab);
    window.location.href = "/index.php?id=3&tab=" + encodeURIComponent(returnTab);
}

// Отправка формы
document.getElementById("editForm").addEventListener("submit", async function(e) {
    e.preventDefault();
    const form = this;
    const formData = new FormData(this);
    if (editPhotoEditor) editPhotoEditor.appendTo(formData);
    const submitButton = form.querySelector("[type=submit]");
    submitButton.disabled = true;
    
    try {
        const response = await fetch("/assets/handlers/update_report.php", {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData
        });
        if (!response.ok) throw new Error("HTTP " + response.status);
        const result = await response.json();
        const msgDiv = document.getElementById("editMessage");
        msgDiv.className = "form-message " + (result.success ? "success" : "error");
        msgDiv.innerHTML = result.message;
        
        if (result.success) {
            setTimeout(function() {
                returnToReports();
            }, 1500);
        } else {
            submitButton.disabled = false;
        }
    } catch (error) {
        console.error("Error:", error);
        document.getElementById("editMessage").className = "form-message error";
        document.getElementById("editMessage").innerHTML = "Ошибка соединения";
        submitButton.disabled = false;
    }
});
</script>
</body>
</html>';

return $output;