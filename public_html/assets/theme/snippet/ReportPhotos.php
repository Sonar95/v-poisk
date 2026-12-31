<?php
require_once __DIR__ . '/WebpImages.php';

// Shared MODX TV photo gallery for missing-person reports.
if (!function_exists('reportPhotoList')) {
    function reportPhotoTvObjects($modx) {
        static $objects = null;
        if ($objects !== null) return $objects;
        $objects = array();
        for ($slot = 2; $slot <= 12; $slot++) {
            $tv = $modx->getObject('modTemplateVar', array('name' => 'photo_' . $slot));
            if (!$tv) {
                $objects = array();
                return $objects;
            }
            $objects[$slot] = $tv;
        }
        return $objects;
    }

    function reportPhotoList($resourceId, $primary = '', $modx = null, $tvValues = null) {
        if (!$modx) throw new RuntimeException('MODX не передан для чтения фотографий.');
        $tvs = reportPhotoTvObjects($modx);
        if (count($tvs) !== 11) throw new RuntimeException('TV photo_2–photo_12 не найдены.');
        $paths = array($primary);
        foreach ($tvs as $slot => $tv) {
            $name = 'photo_' . $slot;
            $paths[] = is_array($tvValues) && array_key_exists($name, $tvValues)
                ? $tvValues[$name]
                : $tv->getValue((int)$resourceId);
        }
        $result = array();
        foreach ($paths as $path) {
            $path = ltrim(trim((string)$path), '/');
            if ($path !== '' && !in_array($path, $result, true)) $result[] = $path;
        }
        return $result;
    }

    function reportPhotoSave($modx, $resourceId, $paths) {
        $paths = array_values($paths);
        $tvs = reportPhotoTvObjects($modx);
        $primary = $modx->getObject('modTemplateVar', array('name' => 'photo'));
        if (!$primary || count($tvs) !== 11) {
            throw new RuntimeException('Не найдены TV для сохранения фотографий.');
        }
        for ($slot = 1; $slot <= 12; $slot++) {
            $tv = $slot === 1 ? $primary : $tvs[$slot];
            $tv->setValue($resourceId, isset($paths[$slot - 1]) ? $paths[$slot - 1] : '');
            if (!$tv->save()) throw new RuntimeException('Не удалось сохранить фото ' . $slot . ' в TV.');
        }
    }

    function reportPhotoUrl($path) {
        $url = preg_match('~^https?://~i', $path) ? $path : MODX_BASE_URL . ltrim($path, '/');
        return vpoiskWebpUrl($url);
    }

    function reportPhotoIncoming($input) {
        if (!$input || !isset($input['name'])) return array();
        $names = is_array($input['name']) ? $input['name'] : array($input['name']);
        $errors = is_array($input['error']) ? $input['error'] : array($input['error']);
        $tmpNames = is_array($input['tmp_name']) ? $input['tmp_name'] : array($input['tmp_name']);
        $sizes = is_array($input['size']) ? $input['size'] : array($input['size']);
        $allowed = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif');
        $result = array();
        foreach ($names as $index => $name) {
            $error = isset($errors[$index]) ? (int)$errors[$index] : UPLOAD_ERR_NO_FILE;
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('Не удалось загрузить фото. Проверьте размер файлов.');
            $tmp = isset($tmpNames[$index]) ? $tmpNames[$index] : '';
            $size = isset($sizes[$index]) ? (int)$sizes[$index] : 0;
            if ($size <= 0 || $size > 8 * 1024 * 1024 || !is_uploaded_file($tmp)) {
                throw new RuntimeException('Каждое фото должно быть не больше 8 МБ.');
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!isset($allowed[$mime]) || @getimagesize($tmp) === false) {
                throw new RuntimeException('Допустимы только изображения JPG, PNG, WEBP и GIF.');
            }
            $result[] = array('tmp' => $tmp, 'extension' => $allowed[$mime]);
            if (count($result) > 12) throw new RuntimeException('Можно загрузить не более 12 фотографий.');
        }
        return $result;
    }

    function reportPhotoStore($resourceId, $existing, $incoming) {
        if (!$incoming) return $existing;
        $resourceId = (int)$resourceId;
        $directory = MODX_BASE_PATH . 'assets/uploads/missing/' . $resourceId . '/';
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            throw new RuntimeException('Не удалось создать папку для фотографий.');
        }
        foreach ($incoming as $file) {
            try { $random = bin2hex(random_bytes(6)); }
            catch (Exception $e) { $random = str_replace('.', '', uniqid('', true)); }
            $name = 'photo-' . date('Ymd-His') . '-' . $random . '.' . $file['extension'];
            if (!move_uploaded_file($file['tmp'], $directory . $name)) {
                throw new RuntimeException('Не удалось сохранить фотографию.');
            }
            @chmod($directory . $name, 0644);
            $path = 'assets/uploads/missing/' . $resourceId . '/' . $name;
            vpoiskWebpUrl(MODX_BASE_URL . $path);
            $existing[] = $path;
        }
        return $existing;
    }

}
