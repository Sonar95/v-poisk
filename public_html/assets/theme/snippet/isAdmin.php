<?php
// Сниппет isAdmin - проверяет, является ли пользователь администратором
$then = $modx->getOption('then', $scriptProperties, '');
$else = $modx->getOption('else', $scriptProperties, '');

// Проверяем, входит ли пользователь в группу Administrator
$isAdmin = $modx->user->isMember('Administrator');

if ($isAdmin) {
    return $then;
} else {
    return $else;
}