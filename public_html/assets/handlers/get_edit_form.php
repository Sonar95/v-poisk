<?php
// Файл /assets/handlers/get_edit_form.php - теперь полная страница
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');

$reportId = isset($_GET['report_id']) ? (int)$_GET['report_id'] : 0;

if (!$reportId) {
    die('Заявка не найдена');
}

if (!$modx->user || !$modx->user->isAuthenticated()) {
    die('Не авторизован');
}

$resource = $modx->getObject('modResource', $reportId);
if (!$resource) {
    die('Заявка не найдена');
}

// Проверяем права
$isAdmin = $modx->user->isMember('Administrator');
$isAuthor = ($resource->get('createdby') == $modx->user->get('id'));

if (!$isAdmin && !$isAuthor) {
    die('Доступ запрещен');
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

$tvClothing = $modx->getObject('modTemplateVar', array('name' => 'clothing'));
$clothingValue = $tvClothing ? $tvClothing->getValue($reportId) : '';

$tvCitizenship = $modx->getObject('modTemplateVar', array('name' => 'citizenship'));
$citizenshipValue = $tvCitizenship ? $tvCitizenship->getValue($reportId) : '';

$tvDescription = $modx->getObject('modTemplateVar', array('name' => 'description_full'));
$descriptionValue = $tvDescription ? $tvDescription->getValue($reportId) : '';

$tvPhoto = $modx->getObject('modTemplateVar', array('name' => 'photo'));
$photoValue = $tvPhoto ? $tvPhoto->getValue($reportId) : '';

// Определяем категорию
$parentId = $resource->get('parent');
$category = '';
if ($parentId == 5 || $parentId == 6 || $parentId == 25) {
    if ($parentId == 5) $category = 'svo';
    elseif ($parentId == 6) $category = 'children';
    elseif ($parentId == 25) $category = 'civilian';
} else {
    $parent = $modx->getObject('modResource', $parentId);
    if ($parent) {
        $grandParentId = $parent->get('parent');
        if ($grandParentId == 5) $category = 'svo';
        elseif ($grandParentId == 6) $category = 'children';
        elseif ($grandParentId == 25) $category = 'civilian';
    }
}

// Специфичные поля для СВО
$tvMissingCategory = $modx->getObject('modTemplateVar', array('name' => 'missing_category'));
$missingCategoryValue = $tvMissingCategory ? $tvMissingCategory->getValue($reportId) : '';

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
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Редактирование заявки</title>
    <script src="https://api-maps.yandex.ru/2.1/?apikey=11111111111111111&lang=ru_RU" type="text/javascript"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: linear-gradient(135deg, #f5f7fa 0%, #eef2f7 100%); font-family: "Segoe UI", Roboto, sans-serif; padding: 40px 20px; }
        .container { max-width: 800px; margin: 0 auto; }
        .form-card { background: white; border-radius: 28px; padding: 30px; box-shadow: 0 20px 35px -12px rgba(0,0,0,0.15); }
        .form-card h1 { color: #023E8A; margin-bottom: 25px; display: flex; align-items: center; gap: 10px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #333; }
        .form-group input, .form-group textarea, .form-group select { width: 100%; padding: 12px 16px; border: 1px solid #ddd; border-radius: 12px; font-size: 16px; }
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
        .photo-preview { margin-top: 10px; }
        .photo-preview img { max-width: 200px; max-height: 200px; object-fit: cover; border-radius: 12px; border: 1px solid #ddd; }
        .buttons { display: flex; gap: 15px; margin-top: 20px; flex-wrap: wrap; }
        @media (max-width: 640px) { .form-row { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="container">
    <div class="form-card">
        <h1><i class="fas fa-edit"></i> Редактирование заявки</h1>
        
        <form id="editForm" enctype="multipart/form-data" action="/assets/handlers/update_report.php" method="POST">
            <input type="hidden" name="id" value="<?php echo $reportId; ?>">
            <input type="hidden" name="action" value="update_report">
            
            <div class="form-group">
                <label><strong>Категория:</strong> <?php echo $category; ?></label>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>ФИО *</label>
                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($fullNameValue); ?>" required>
                </div>
                <div class="form-group">
                    <label>Дата рождения</label>
                    <input type="date" name="birth_date" value="<?php echo $birthDateValue; ?>">
                </div>
            </div>
            
            <?php if ($category == 'svo'): ?>
            <div class="form-row">
                <div class="form-group">
                    <label>Категория (Военный/Ополченец)</label>
                    <select name="missing_category">
                        <option value="">-- Выберите --</option>
                        <option value="Военный" <?php echo $missingCategoryValue == 'Военный' ? 'selected' : ''; ?>>Военный</option>
                        <option value="Ополченец" <?php echo $missingCategoryValue == 'Ополченец' ? 'selected' : ''; ?>>Ополченец</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Позывной</label>
                    <input type="text" name="call_sign" value="<?php echo htmlspecialchars($callSignValue); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Воинская часть</label>
                    <input type="text" name="military_unit" value="<?php echo htmlspecialchars($militaryUnitValue); ?>">
                </div>
                <div class="form-group">
                    <label>Род войск</label>
                    <input type="text" name="troop_type" value="<?php echo htmlspecialchars($troopTypeValue); ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Дата последней связи</label>
                    <input type="date" name="last_contact_date" value="<?php echo $lastContactDateValue; ?>">
                </div>
                <div class="form-group">
                    <label>Без вести пропавший с</label>
                    <input type="date" name="missing_since_date" value="<?php echo $missingSinceDateValue; ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Направление пропажи</label>
                <input type="text" name="direction" value="<?php echo htmlspecialchars($directionValue); ?>">
            </div>
            <?php endif; ?>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Дата пропажи</label>
                    <input type="date" name="missing_date" value="<?php echo $missingDateValue; ?>">
                </div>
                <div class="form-group">
                    <label>Город пропажи</label>
                    <input type="text" name="city" value="<?php echo htmlspecialchars($cityValue); ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label>Место пропажи</label>
                <input type="text" name="location" value="<?php echo htmlspecialchars($locationValue); ?>">
            </div>
            
            <div class="form-group">
                <label>Место пропажи на карте</label>
                <div id="editMap"></div>
                <input type="text" id="edit_coordinates" name="coordinates" value="<?php echo htmlspecialchars($coordinatesValue); ?>" placeholder="Нажмите на карту, чтобы выбрать место" readonly style="margin-top:10px;">
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Приметы</label>
                    <textarea name="features" rows="3"><?php echo htmlspecialchars($featuresValue); ?></textarea>
                </div>
                <div class="form-group">
                    <label>Особые приметы</label>
                    <textarea name="special_features" rows="3"><?php echo htmlspecialchars($specialFeaturesValue); ?></textarea>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Был одет</label>
                    <textarea name="clothing" rows="2"><?php echo htmlspecialchars($clothingValue); ?></textarea>
                </div>
                <div class="form-group">
                    <label>Гражданство</label>
                    <input type="text" name="citizenship" value="<?php echo htmlspecialchars($citizenshipValue); ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label>Описание обстоятельств</label>
                <textarea name="description_full" rows="4"><?php echo htmlspecialchars($descriptionValue); ?></textarea>
            </div>
            
            <div class="form-group">
                <label>Фотография</label>
                <input type="file" name="photo" accept="image/*">
                <div class="photo-preview" id="photoPreview">
                    <?php if (!empty($photoValue)): ?>
                        <img src="<?php echo MODX_BASE_URL . $photoValue; ?>">
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="buttons">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Сохранить</button>
                <button type="button" class="btn btn-secondary" onclick="window.location.href='index.php?id=3'"><i class="fas fa-times"></i> Отмена</button>
            </div>
            <div id="editMessage" class="form-message"></div>
        </form>
    </div>
</div>

<script>
// Превью фото
document.querySelector("[name=photo]").addEventListener("change", function(e) {
    const preview = document.getElementById("photoPreview");
    preview.innerHTML = "";
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(ev) {
            const img = document.createElement("img");
            img.src = ev.target.result;
            preview.appendChild(img);
        };
        reader.readAsDataURL(file);
    }
});

// Карта
let editMapInstance, editPlacemark;

function initEditMap() {
    const container = document.getElementById('editMap');
    if (!container) {
        setTimeout(initEditMap, 500);
        return;
    }
    
    if (typeof ymaps === 'undefined') {
        setTimeout(initEditMap, 500);
        return;
    }
    
    let center = [55.751574, 37.573856];
    let coordsValue = document.getElementById('edit_coordinates').value;
    if (coordsValue) {
        const parts = coordsValue.split(',');
        if (parts.length === 2) {
            center = [parseFloat(parts[0]), parseFloat(parts[1])];
        }
    }
    
    ymaps.ready(function() {
        editMapInstance = new ymaps.Map('editMap', {
            center: center,
            zoom: 14,
            controls: ['zoomControl']
        });
        
        if (coordsValue) {
            const parts = coordsValue.split(',');
            if (parts.length === 2) {
                editPlacemark = new ymaps.Placemark(
                    [parseFloat(parts[0]), parseFloat(parts[1])],
                    {},
                    { preset: 'islands#redCircleIcon' }
                );
                editMapInstance.geoObjects.add(editPlacemark);
            }
        }
        
        editMapInstance.events.add('click', function(e) {
            const coords = e.get('coords');
            if (editPlacemark) {
                editMapInstance.geoObjects.remove(editPlacemark);
            }
            editPlacemark = new ymaps.Placemark(coords, {}, { preset: 'islands#redCircleIcon' });
            editMapInstance.geoObjects.add(editPlacemark);
            document.getElementById('edit_coordinates').value = coords.join(',');
        });
    });
}

// Запускаем карту после загрузки
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(initEditMap, 1000);
});

// Обработка отправки формы
document.getElementById("editForm").addEventListener("submit", async function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    
    try {
        const response = await fetch("/assets/handlers/update_report.php", {
            method: "POST",
            body: formData
        });
        const result = await response.json();
        const msgDiv = document.getElementById("editMessage");
        msgDiv.className = "form-message " + (result.success ? "success" : "error");
        msgDiv.innerHTML = result.message;
        
        if (result.success) {
            setTimeout(function() {
                window.location.href = "/index.php?id=3";
            }, 1500);
        }
    } catch (error) {
        console.error("Error:", error);
        document.getElementById("editMessage").className = "form-message error";
        document.getElementById("editMessage").innerHTML = "Ошибка соединения";
    }
});
</script>

</body>
</html>