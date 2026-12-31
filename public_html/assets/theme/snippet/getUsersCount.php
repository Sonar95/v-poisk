<?php
// Сниппет getUsersCount - возвращает количество зарегистрированных пользователей

$conditions = array(
    'active' => 1
);

$count = $modx->getCount('modUser', $conditions);
return $count;