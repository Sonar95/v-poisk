<?php
// Сниппет getAllUsers - выводит последних 20 пользователей (только для админов)

if (!$modx->user->isMember('Administrator')) {
    return '<div class="empty-state"><i class="fas fa-lock"></i><p>Доступ ограничен</p></div>';
}

$search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';

// Получаем ID администраторов
$adminGroup = $modx->getObject('modUserGroup', array('name' => 'Administrator'));
$adminIds = array();
if ($adminGroup) {
    $members = $adminGroup->getMany('UserGroupMembers');
    foreach ($members as $member) {
        $adminIds[] = $member->get('member');
    }
}

$adminIdsStr = !empty($adminIds) ? implode(',', $adminIds) : '0';

// Формируем SQL
$sql = "SELECT 
            u.id,
            u.username,
            u.active,
            u.createdon,
            up.fullname,
            up.email,
            up.phone,
            up.post_limit
        FROM users u
        LEFT JOIN user_attributes up ON u.id = up.internalKey
        WHERE u.id NOT IN ({$adminIdsStr})";

if (!empty($search)) {
    $searchEscaped = addslashes($search);
    $sql .= " AND (up.fullname LIKE '%{$searchEscaped}%' OR up.email LIKE '%{$searchEscaped}%' OR u.username LIKE '%{$searchEscaped}%')";
}

// Сортировка по дате регистрации DESC (сначала новые) и лимит 20
$sql .= " ORDER BY u.createdon DESC LIMIT 20";

$result = $modx->query($sql);
$users = $result->fetchAll(PDO::FETCH_ASSOC);

if (empty($users)) {
    return '<div class="empty-state"><i class="fas fa-users"></i><p>Пользователи не найдены</p></div>';
}

$output = '';
foreach ($users as $user) {
    $id = (int)$user['id'];
    $username = htmlspecialchars($user['username']);
    $fullname = htmlspecialchars($user['fullname'] ?: $username);
    $email = htmlspecialchars($user['email'] ?: '');
    $phone = htmlspecialchars($user['phone'] ?: '');
    
    $timestamp = (int)$user['createdon'];
    if ($timestamp > 0) {
        $createdon = date('d.m.Y', $timestamp);
    } else {
        $createdon = 'Дата не указана';
    }
    
    $active = (int)$user['active'];
    $postLimit = (int)$user['post_limit'];
    if ($postLimit <= 0) $postLimit = 3;
    
    $output .= '
    <div class="user-card" data-id="' . $id . '">
        <div class="user-info">
            <div class="user-avatar">
                <i class="fas fa-user"></i>
            </div>
            <div class="user-details">
                <h4>' . $fullname . '</h4>
                <p><i class="fas fa-envelope"></i> ' . $email . '</p>
                ' . (!empty($phone) ? '<p><i class="fas fa-phone"></i> ' . $phone . '</p>' : '') . '
                <p><i class="fas fa-calendar-alt"></i> Регистрация: ' . $createdon . '</p>
                <div class="user-limit">
                    <label>Лимит заявок:</label>
                    <input type="number" class="limit-input" value="' . $postLimit . '" min="1" max="100" data-user-id="' . $id . '">
                    <button class="btn-save-limit" onclick="saveUserLimit(' . $id . ')"><i class="fas fa-save"></i> Сохранить</button>
                </div>
            </div>
        </div>
        <div class="user-actions">
            <span class="user-status ' . ($active ? 'active' : 'blocked') . '">' . ($active ? 'Активен' : 'Заблокирован') . '</span>
            <button class="btn-edit" onclick="toggleUserStatus(' . $id . ', ' . ($active ? '1' : '0') . ')">
                <i class="fas fa-ban"></i> ' . ($active ? 'Заблокировать' : 'Разблокировать') . '
            </button>
        </div>
    </div>';
}

return $output;