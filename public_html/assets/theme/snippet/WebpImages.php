<?php
// Only public raster uploads and editorial photos are eligible for conversion.
function vpoiskWebpPath($url) {
    $parts = parse_url((string)$url);
    if (!$parts || (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true))) return null;
    if (isset($parts['host']) && !in_array(strtolower($parts['host']), ['v-poisk.ru', 'www.v-poisk.ru'], true)) return null;
    $path = ltrim(rawurldecode($parts['path'] ?? ''), '/');
    if (!preg_match('~^assets/(?:uploads/missing|images)/.+\.(?:jpe?g|png|gif)$~iD', $path)
        || preg_match('~[\x00-\x1f\x7f]|(?:^|/)\.\.?(/|$)~', $path) || strpos($path, chr(92)) !== false) {
        return null;
    }
    return $path;
}

function vpoiskWebpSource($path) {
    $base = dirname(__DIR__, 3);
    $directory = strpos($path, 'assets/images/') === 0 ? 'assets/images' : 'assets/uploads/missing';
    $root = realpath($base . '/' . $directory);
    $file = realpath($base . '/' . $path);
    return $root && $file && strpos($file, $root . DIRECTORY_SEPARATOR) === 0 && is_file($file) ? $file : null;
}

function vpoiskWebpVersion($source) {
    $stat = stat($source);
    return $stat ? substr(hash('sha256', $source . ':' . $stat['mtime'] . ':' . $stat['ctime'] . ':' . $stat['size']), 0, 24) : null;
}

function vpoiskGenerateWebp($source, $target) {
    $directory = dirname($target);
    $tmp = null;
    try {
        $size = @getimagesize($source);
        $format = ['image/jpeg'=>'JPEG', 'image/png'=>'PNG', 'image/gif'=>'GIF'][$size['mime'] ?? ''] ?? null;
        if (!$format || $size[0] * $size[1] > ($format === 'JPEG' ? 100000000 : 24000000)
            || filesize($source) > 16 * 1024 * 1024) return false;
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) return false;
        $tmp = tempnam($directory, 'webp-');
        if (!$tmp) return false;

        $image = new Imagick();
        $image->pingImage($format . ':' . $source);
        if ($image->getNumberImages() > 1 && $image->getNumberImages() * $size[0] * $size[1] > 24000000) {
            return false;
        }
        $image->clear();
        if ($format === 'JPEG') $image->setOption('jpeg:size', '1800x1800');
        $image->readImage($format . ':' . $source);
        if ($image->getNumberImages() > 1) $image = $image->coalesceImages();
        foreach ($image as $frame) {
            $frame->autoOrient();
            if (max($frame->getImageWidth(), $frame->getImageHeight()) > 1800) {
                $frame->thumbnailImage(1800, 1800, true);
            }
            $frame->setImagePage(0, 0, 0, 0);
            $frame->stripImage();
            $frame->setImageFormat('webp');
            $frame->setImageCompressionQuality(82);
        }
        $image->setFirstIterator();
        return $image->writeImages('webp:' . $tmp, true) && filesize($tmp) > 0 && @rename($tmp, $target);
    } catch (Throwable $error) {
        return false;
    } finally {
        if ($tmp && is_file($tmp)) @unlink($tmp);
    }
}

function vpoiskWebpUrl($url) {
    static $resolved = [];
    if (isset($resolved[$url])) return $resolved[$url];
    $path = vpoiskWebpPath($url);
    $source = $path ? vpoiskWebpSource($path) : null;
    $version = $source ? vpoiskWebpVersion($source) : null;
    if (!$version) return $resolved[$url] = $url;

    $relative = 'assets/cache/image-webp/' . $version . '.webp';
    $publicFile = dirname(__DIR__, 3) . '/' . $relative;
    if (is_file($publicFile)) return $resolved[$url] = '/' . $relative;

    $cachedFile = MODX_CORE_PATH . 'cache/image-webp/' . $version . '.webp';
    if (!is_file($cachedFile) && !vpoiskGenerateWebp($source, $cachedFile) && !is_file($cachedFile)) {
        return $resolved[$url] = $url;
    }
    $publicDirectory = dirname($publicFile);
    if (!is_dir($publicDirectory) && !@mkdir($publicDirectory, 0755, true) && !is_dir($publicDirectory)) {
        return $resolved[$url] = $url;
    }
    // A hard link exposes only this WebP. Copy atomically if the host disallows links.
    @chmod($cachedFile, 0644);
    if (!@link($cachedFile, $publicFile) && !is_file($publicFile)) {
        $tmp = tempnam($publicDirectory, 'webp-');
        if ($tmp) {
            if (@copy($cachedFile, $tmp) && @chmod($tmp, 0644)) @rename($tmp, $publicFile);
            if (is_file($tmp)) @unlink($tmp);
        }
    }

    return $resolved[$url] = is_file($publicFile) ? '/' . $relative : $url;
}
