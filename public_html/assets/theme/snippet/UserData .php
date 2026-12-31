<?php
// Сниппет UserData
if (!$modx->user || !$modx->user->isAuthenticated($modx->context->key)) {
    return '';
}

$user = $modx->user;
$userId = $user->get('id');
$profile = $user->Profile;

// Получаем лимит напрямую из БД (а не из кэша)
$postLimit = 3;
$sql = "SELECT `post_limit` FROM `user_attributes` WHERE `internalKey` = {$userId}";
$result = $modx->query($sql);
if ($result && $row = $result->fetch(PDO::FETCH_ASSOC)) {
    $postLimit = (int)$row['post_limit'];
    if ($postLimit <= 0) $postLimit = 3;
}

// Для администратора - безлимит
$isAdmin = $user->isMember('Administrator');
if ($isAdmin) {
    $postLimit = -1;
}

$modx->setPlaceholder('user.id', $user->get('id'));
$modx->setPlaceholder('user.username', $user->get('username'));
$modx->setPlaceholder('user.fullname', $profile ? $profile->get('fullname') : '');
$modx->setPlaceholder('user.email', $profile ? $profile->get('email') : '');
$modx->setPlaceholder('user.phone', $profile ? $profile->get('phone') : '');
$modx->setPlaceholder('user.about', $profile ? $profile->get('about') : '');
$modx->setPlaceholder('user.createdon', $user->get('createdon'));
$modx->setPlaceholder('user.post_limit', $postLimit);
$modx->setPlaceholder('user.is_admin', $isAdmin ? 1 : 0);

return '';