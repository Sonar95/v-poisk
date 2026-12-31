<?php

if (!function_exists('missingDirectionDefaults')) {
    function missingDirectionDefaults() {
        return array(
            'Белгородская область',
            'Брянская область',
            'Курская область',
            'Сумская область',
            'Харьковская область',
            'Луганская область (ЛНР)',
            'Донецкая область (ДНР)',
            'Днепропетровская область',
            'Запорожская область',
            'Херсонская область',
            'Николаевская область',
            'Черниговская область',
            'Крым',
            'Другой регион',
            'Регион неизвестен',
        );
    }
}

if (!function_exists('normalizeMissingDirections')) {
    function normalizeMissingDirections($text) {
        $choices = array();
        $seen = array();
        foreach (preg_split('/\r\n|\r|\n/', (string)$text) as $line) {
            $choice = trim($line);
            if ($choice === '') continue;
            $key = mb_strtolower($choice, 'UTF-8');
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $choices[] = $choice;
        }
        return $choices;
    }
}

if (!function_exists('getMissingDirections')) {
    function getMissingDirections($modx) {
        $setting = $modx->getObject('modSystemSetting', array('key' => 'missing_directions'));
        if (!$setting) return missingDirectionDefaults();
        $choices = normalizeMissingDirections($setting->get('value'));
        return $choices ? $choices : missingDirectionDefaults();
    }
}
