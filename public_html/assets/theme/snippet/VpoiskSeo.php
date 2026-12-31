<?php
$resource = $modx->resource;
$defaultTitle = 'Поиск пропавших людей — база ориентировок и подача заявки | V-POISK';
$defaultDescription = 'Поиск пропавших без вести людей в России. Найдите человека по фамилии, просмотрите ориентировки с фотографиями или подайте заявку на поиск близкого человека.';
$title = trim((string)$resource->get('longtitle')) ?: $defaultTitle;
$description = trim((string)$resource->get('description')) ?: $defaultDescription;
$ogDescription = $description;

if ((int)$resource->get('id') === 3) {
    $title = $resource->get('pagetitle') . ' | ППЛ - Поиск пропавших людей';
    $description = $resource->get('description') ?: 'Поиск пропавших людей. Единая база данных, координация волонтеров и помощь семьям. Сообщить о пропавшем, посмотреть ориентировки, присоединиться к поиску.';
    $ogDescription = $resource->get('description') ?: 'Поиск пропавших людей. Единая база данных, координация волонтеров и помощь семьям.';
} elseif ((int)$resource->get('template') === 2) {
    return $modx->runSnippet('ReportMeta');
}

$escape = static function ($value) {
    return str_replace(['[', ']'], ['&#91;', '&#93;'], htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
};
return '<title>' . $escape($title) . '</title>' . "\n"
    . '<meta name="description" content="' . $escape($description) . '">' . "\n"
    . '<meta property="og:title" content="' . $escape($title) . '">' . "\n"
    . '<meta property="og:description" content="' . $escape($ogDescription) . '">';