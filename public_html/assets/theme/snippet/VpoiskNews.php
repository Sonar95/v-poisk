<?php
$catalogId = 342;
$articleTemplate = 6;
$escape = static function ($value) {
    return str_replace(['[', ']'], ['&#91;', '&#93;'], htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
};
$isAdmin = $modx->user && $modx->user->isAuthenticated('web') && $modx->user->isMember('Administrator');
$catalogUrl = $modx->makeUrl($catalogId);
$input = static function ($key) {
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
};
require_once MODX_CORE_PATH . 'components/vpoisk/src/NewsArticle.php';
$categories = \Vpoisk\NewsArticle::CATEGORIES;
$selectedCategory = 'project';
require_once MODX_ASSETS_PATH . 'theme/snippet/WebpImages.php';
$validVideoUrl = static function ($value) {
    return strlen($value) <= 2048 && filter_var($value, FILTER_VALIDATE_URL) &&
        preg_match('~^https?://~i', $value) && parse_url($value, PHP_URL_USER) === null;
};
$readVideo = static function ($article) use ($modx) {
    $tv = $modx->getObject('modTemplateVar', ['name' => 'news_video']);
    if (!$tv) return '';
    $row = $modx->getObject('modTemplateVarResource', ['tmplvarid' => $tv->get('id'), 'contentid' => $article->get('id')]);
    return trim((string)($row ? $row->get('value') : ''));
};
$embedVideo = static function ($url) {
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    $path = (string)parse_url($url, PHP_URL_PATH);
    parse_str((string)parse_url($url, PHP_URL_QUERY), $params);
    if (in_array($host, ['youtube.com','www.youtube.com','m.youtube.com','youtu.be','www.youtube-nocookie.com'], true)) {
        $id = $host === 'youtu.be' ? trim($path, '/') : ($path === '/watch' ? ($params['v'] ?? '') : preg_replace('~^/(?:embed|shorts|live)/~', '', $path));
        if (is_string($id) && preg_match('~^[\w-]{11}$~D', $id)) return 'https://www.youtube-nocookie.com/embed/' . $id;
    }
    if (in_array($host, ['rutube.ru','www.rutube.ru'], true) && preg_match('~^/(?:video|play/embed)/([a-f0-9]{32})/?$~iD', $path, $match)) {
        $access = $params['p'] ?? '';
        return 'https://rutube.ru/play/embed/' . $match[1] . (is_string($access) && $access !== '' ? '?p=' . rawurlencode($access) : '');
    }
    if (in_array($host, ['vk.com','www.vk.com','vkvideo.ru','www.vkvideo.ru','m.vk.com'], true)) {
        if (isset($params['z']) && is_string($params['z']) && preg_match('~^video-?\d+_\d+(?:/|$)~', $params['z'])) {
            $path = '/' . explode('/', $params['z'], 2)[0];
        }
        $owner = $params['oid'] ?? '';
        $video = $params['id'] ?? '';
        if (preg_match('~^/video(-?\d+)_(\d+)/?$~D', $path, $match)) [, $owner, $video] = $match;
        if (is_string($owner) && is_string($video) && preg_match('~^-?\d+$~D', $owner) && ctype_digit($video)) {
            $embedParams = ['oid' => $owner, 'id' => $video];
            if (is_string($params['hash'] ?? null) && preg_match('~^[a-z0-9]+$~iD', $params['hash'])) $embedParams['hash'] = $params['hash'];
            return 'https://vkvideo.ru/video_ext.php?' . http_build_query($embedParams);
        }
    }
    return '';
};
$renderMedia = static function (array $files) use ($escape, $embedVideo) {
    $html = '';
    foreach ($files as $file) {
        $url = $escape($file['url']);
        if ($file['kind'] === 'video-link') {
            $embed = $embedVideo($file['url']);
            if ($embed) $html .= '<iframe class="portal-news__video-frame" src="' . $escape($embed) . '" title="Видео новости" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen style="display:block;width:100%;aspect-ratio:16/9;border:0;border-radius:12px"></iframe>';
            else $html .= '<a class="portal-news__video-link" href="' . $url . '" target="_blank" rel="noopener noreferrer"><i class="fas fa-play" aria-hidden="true"></i> Смотреть видео <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>';
        } elseif ($file['kind'] === 'video') {
            $html .= '<video src="' . $url . '" controls preload="none" playsinline></video>';
        } else {
            $html .= '<img src="' . $escape(vpoiskWebpUrl($file['url'])) . '" alt="' . $escape($file['alt']) . '" loading="lazy" decoding="async">';
        }
    }
    return $html ? '<div class="portal-news__media">' . $html . '</div>' : '';
};
// Keep the original TV keys for past votes and older clients. Each vote counts as one like.
$emoji = ['❤️', '👍', '🙏', '🔥', '👏'];
$metadata = static function ($article) use ($validVideoUrl, $readVideo) {
    [$category, $media] = \Vpoisk\NewsArticle::metadata($article);
    $video = $readVideo($article);
    if ($validVideoUrl($video) && !in_array($video, array_column($media, 'url'), true)) {
        $path = (string)parse_url($video, PHP_URL_PATH);
        $media[] = [
            'url' => $video,
            'kind' => preg_match('~\.(?:mp4|webm|mov|ogv)$~i', $path) ? 'video' : 'video-link',
            'alt' => '',
        ];
    }
    return [$category, $media];
};
$articleLink = static function ($article) use ($modx) {
    // A new URI can be present before the MODX alias map has been refreshed.
    return $modx->makeUrl($article->get('id')) ?: MODX_BASE_URL . ltrim((string)$article->get('uri'), '/');
};
if (!empty($homepageNews)) {
    $query = $modx->newQuery('modResource', [
        'parent' => $catalogId, 'template' => $articleTemplate, 'context_key' => 'web', 'published' => 1, 'deleted' => 0,
    ]);
    $query->sortby('publishedon', 'DESC');
    $query->sortby('id', 'DESC');
    $query->limit(3);
    $html = '';
    foreach ($modx->getIterator('modResource', $query) as $article) {
        [, $media] = $metadata($article);
        $photo = '/assets/images/404.webp';
        foreach ($media as $file) {
            if ($file['kind'] === 'photo') { $photo = $file['url']; break; }
        }
        $title = $escape($article->get('pagetitle'));
        $intro = trim((string)$article->get('introtext'));
        $date = $article->get('publishedon');
        $timestamp = is_numeric($date) ? (int)$date : strtotime((string)$date);
        $url = $articleLink($article);
        $compact = $intro === '' ? ' style="align-self: start"' : '';
        $html .= '<article class="news-card"' . $compact . '><img class="news-img" src="' . $escape(vpoiskWebpUrl($photo)) . '" alt="' . $title . '" loading="lazy" decoding="async">
            <div class="news-content">' . ($timestamp ? '<time class="news-date" datetime="' . date('Y-m-d', $timestamp) . '">' . date('d.m.Y', $timestamp) . '</time>' : '') .
            '<h3 class="news-title">' . $title . '</h3>' .
            ($intro !== '' ? '<div class="news-desc">' . $escape($intro) . '</div>' : '') . '
            <a class="btn" href="' . $escape($url) . '">Подробнее</a></div></article>';
    }
    return $html;
}
// The same rules apply to the catalogue, direct article links and the POST endpoint.
$manager = $modx->getAuthenticatedUser('mgr');
$skipViews = $isAdmin || ($modx->user && $modx->user->get('sudo'))
    || ($manager && ($manager->get('sudo') || $manager->isMember('Administrator')));
$viewerId = $modx->user && $modx->user->isAuthenticated('web') ? (int)$modx->user->get('id') : 0;
$browser = $_COOKIE['vpoisk_news_browser'] ?? '';
if (!is_string($browser) || !preg_match('/^[a-f0-9]{32}$/D', $browser)) $browser = '';
if (!$skipViews && !headers_sent() && (empty($engagementRequest) || $input('action') === 'view')) {
    // Issue the browser ID before the first impression, so simultaneous requests share it.
    if ($browser === '' && empty($engagementRequest)) $browser = bin2hex(random_bytes(16));
    if ($browser !== '') {
        setcookie('vpoisk_news_browser', $browser, [
            'expires' => time() + 86400, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}

// Resolve ownership from the authenticated web session on every request.
// An account never reads or replaces the guest vote on a shared device.
if ($viewerId) {
    $liker = 'user:' . $viewerId;
} else {
    $liker = $_COOKIE['vpoisk_news_liker'] ?? $_SESSION['vpoisk_news_liker'] ?? '';
    if (!is_string($liker) || !preg_match('/^[a-f0-9]{32}$/D', $liker)) $liker = '';
}
// On the article page getTVValue() can return a cached count and a stale selection.
$likesTv = $modx->getObject('modTemplateVar', ['name' => 'news_likes']);
$readLikes = static function ($article, $liker) use ($emoji, $modx, $likesTv, $viewerId) {
    $id = (int)$article->get('id');
    $row = $likesTv ? $modx->getObject('modTemplateVarResource', ['tmplvarid' => $likesTv->get('id'), 'contentid' => $id]) : null;
    $value = $row ? $row->get('value') : 0;
    $data = is_numeric($value) ? ['❤️' => (int)$value] : json_decode((string)$value, true);
    $counts = [];
    foreach ($emoji as $symbol) $counts[$symbol] = max(0, (int)($data[$symbol] ?? 0));
    $voters = is_array($data['voters'] ?? null) ? $data['voters'] : [];
    $key = $liker === '' ? '' : substr(hash('sha256', $id . ':' . $liker), 0, 32);
    $legacyGuest = $viewerId ? '' : ($_SESSION['vpoisk_news_reactions'][$id] ?? '');
    $selected = $voters[$key] ?? $legacyGuest;
    return [$counts, empty($counts[$selected]) ? '' : $selected, $voters, $key];
};
$engagement = static function ($article) use ($readLikes, $liker, $skipViews) {
    $id = (int)$article->get('id');
    [$counts, $selected] = $readLikes($article, $liker);
    $html = '<div class="portal-news__engagement" data-news-engagement="' . $id . '"' . ($skipViews ? ' data-news-no-view' : '') . '>';
    $html .= '<button type="button" class="portal-news__like" data-news-like aria-label="Нравится" aria-describedby="news-likes-' . $id . '" aria-pressed="' . ($selected !== '' ? 'true' : 'false') . '">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 20.5C10.7 20.5 2 14.4 2 9a5.5 5.5 0 0 1 10-3 5.5 5.5 0 0 1 10 3c0 5.4-8.7 11.5-10 11.5Z"/>
        </svg>
        <span id="news-likes-' . $id . '" data-news-like-count>' . array_sum($counts) . '</span>
    </button>';
    return $html . '<span class="portal-news__views"><i class="far fa-eye" aria-hidden="true"></i> <span class="portal-news__sr-only">Просмотры:</span> <span data-news-views>' . max(0, (int)$article->getTVValue('news_views')) . '</span></span><span class="portal-news__engagement-error" role="status"></span></div>';
};
if (!empty($engagementRequest)) {
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = $input('action');
    $symbol = $input('reaction');
    $requestedLike = $input('liked');
    $article = $id ? $modx->getObject('modResource', ['id' => $id, 'parent' => $catalogId, 'template' => $articleTemplate, 'context_key' => 'web', 'published' => 1, 'deleted' => 0]) : null;
    if (!$article || !in_array($action, ['view', 'like', 'react'], true)
        || ($action === 'like' && !in_array($requestedLike, ['0', '1'], true))
        || ($action === 'react' && !in_array($symbol, $emoji, true))) {
        http_response_code(400);
        return '{"success":false}';
    }
    $lock = fopen(MODX_CORE_PATH . 'cache/vpoisk-news-engagement.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        if ($lock) fclose($lock);
        http_response_code(503);
        return '{"success":false}';
    }
    try {
        $tv = $action === 'view' ? $modx->getObject('modTemplateVar', ['name' => 'news_views']) : $likesTv;
        if (!$tv) throw new RuntimeException('News engagement TV missing');
        $saveValue = static function ($value) use ($modx, $tv, $id) {
            $key = ['tmplvarid' => $tv->get('id'), 'contentid' => $id];
            $row = $modx->getObject('modTemplateVarResource', $key);
            if (!$row) {
                $row = $modx->newObject('modTemplateVarResource');
                $row->fromArray($key, '', true);
            }
            $row->set('value', (string)$value);
            return $row->save();
        };
        $views = max(0, (int)$article->getTVValue('news_views'));
        if ($action !== 'view' && $liker === '') $liker = bin2hex(random_bytes(16));
        [$counts, $selected, $voters, $voterKey] = $readLikes($article, $liker);
        $counted = false;
        if ($action === 'view' && !$skipViews && ($viewerId || $browser !== '')) {
            // The existing engagement lock serializes the read/modify/write of the TV.
            // Persist the marker and counter in one transaction. Revisits do not restart the clock.
            $now = time();
            $cutoff = $now - 86400;
            $identities = [];
            if ($viewerId) $identities[] = 'user:' . $viewerId;
            if ($browser !== '') $identities[] = 'browser:' . $browser;
            if (!$modx->beginTransaction()) throw new RuntimeException('News view transaction failed');
            try {
                $readView = $modx->prepare('SELECT viewed_at FROM vpoisk_news_view_window
                    WHERE article_id = ? AND visitor_key = UNHEX(?) FOR UPDATE');
                $markView = $modx->prepare('INSERT INTO vpoisk_news_view_window (article_id, visitor_key, viewed_at)
                    VALUES (?, UNHEX(?), ?) ON DUPLICATE KEY UPDATE viewed_at = ?');
                $seen = [];
                foreach ($identities as $identity) {
                    $key = hash('sha256', $id . ':' . $identity);
                    if (!$readView->execute([$id, $key])) throw new RuntimeException('News view lookup failed');
                    $seen[$key] = (int)$readView->fetchColumn();
                    $readView->closeCursor();
                }
                $last = max($seen);
                if ($last <= $cutoff) {
                    if (!$saveValue(++$views)) throw new RuntimeException('News view save failed');
                    $counted = true;
                    $last = $now;
                }
                foreach ($seen as $key => $stamp) {
                    if ($stamp < $last && !$markView->execute([$id, $key, $last, $last])) {
                        throw new RuntimeException('News view marker failed');
                    }
                }
                if (!$modx->commit()) throw new RuntimeException('News view commit failed');
            } catch (Throwable $e) {
                $modx->rollBack();
                throw $e;
            }
            // Bounded housekeeping uses the expiry index. Expired rows never block a view.
            $modx->exec('DELETE FROM vpoisk_news_view_window WHERE viewed_at <= ' . $cutoff . ' LIMIT 50');
        }
        if ($action === 'like') {
            // Set the requested state, so a retry or a stale tab cannot toggle it back.
            $symbol = $requestedLike === '1' ? ($selected ?: '❤️') : '';
        } elseif ($action === 'react' && $symbol === $selected) {
            $symbol = '';
        }
        if ($action !== 'view') {
            if ($selected !== $symbol || ($voters[$voterKey] ?? '') !== $symbol) {
                if ($selected !== '') $counts[$selected]--;
                $selected = $symbol;
                if ($selected !== '') {
                    $counts[$selected]++;
                    $voters[$voterKey] = $selected;
                } else {
                    unset($voters[$voterKey]);
                }
                $value = json_encode($counts + ['voters' => $voters], JSON_UNESCAPED_UNICODE);
                if (!$value || !$saveValue($value)) throw new RuntimeException('News like save failed');
            }
            if (!$viewerId) {
                unset($_SESSION['vpoisk_news_reactions'][$id]);
                $_SESSION['vpoisk_news_liker'] = $liker;
                if (!headers_sent()) {
                    setcookie('vpoisk_news_liker', $liker, [
                        'expires' => time() + 365 * 86400, 'path' => '/', 'secure' => true,
                        'httponly' => true, 'samesite' => 'Lax',
                    ]);
                }
            }
        }
        return json_encode([
            'success' => true, 'views' => $views, 'counted' => $counted,
            'likes' => array_sum($counts), 'liked' => $selected !== '',
            'reactions' => $counts, 'selected' => $selected,
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        $modx->log(modX::LOG_LEVEL_ERROR, $e->getMessage());
        http_response_code(500);
        return '{"success":false}';
    } finally {
        fclose($lock);
    }
}
// Keep soft line breaks and paragraph breaks distinct when editing the same story.
$plainStory = static function ($html) {
    $html = preg_replace('~<br\s*/?>\R?~i', "\n", $html);
    $html = preg_replace('~</p>\s*~i', "\n\n", $html);
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
};
$editUrl = static function ($id) use ($catalogUrl) {
    return $catalogUrl . (strpos($catalogUrl, '?') === false ? '?' : '&') . 'edit_news=' . (int)$id;
};
$aboutDialog = '<dialog class="portal-news__about-dialog" aria-labelledby="newsAboutTitle">
        <header><h2 id="newsAboutTitle">О новостной ленте</h2><form method="dialog"><button aria-label="Закрыть">×</button></form></header>
        <div><p>Здесь появляются сводки, события проекта и полезная информация для родственников. Новости расположены от новых к более ранним.</p>
        <p>Публикации могут содержать текст, фотографии и видео. Нажмите на заголовок, чтобы открыть новость на отдельной странице. Можно поставить лайк, сохранить запись или поделиться ссылкой.</p></div>
    </dialog>';
$newsActions = static function ($id, $url, $showLabel = false) use ($escape) {
    return '<button type="button" class="portal-news__bookmark portal-news__share" data-news-share="' . $escape($url) . '" aria-label="Поделиться" title="Поделиться" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.65 10.56 15.35 6.94 M8.65 13.44 15.35 17.06"/><g fill="currentColor" fill-opacity=".11"><circle cx="6" cy="12" r="3"/><circle cx="18" cy="5.5" r="3"/><circle cx="18" cy="18.5" r="3"/></g></svg>' .
        ($showLabel ? '<span>Поделиться</span>' : '') .
    '</button>
    <button type="button" class="portal-news__bookmark" data-news-save="' . (int)$id . '" aria-label="Сохранить новость" aria-pressed="false" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path fill="currentColor" fill-opacity=".11" d="M5 6.5A3.5 3.5 0 0 1 8.5 3h7A3.5 3.5 0 0 1 19 6.5v13a1.4 1.4 0 0 1-2.14 1.19l-3.8-2.37a2 2 0 0 0-2.12 0l-3.8 2.37A1.4 1.4 0 0 1 5 19.5Z"/></svg>
    </button>';
};
if (!empty($articlePage)) {
    $article = $modx->resource;
    [$key, $media] = $metadata($article);
    $title = $escape($article->get('pagetitle'));
    $formatStoryDate = static function ($value, $withTime = false) {
        $timestamp = is_numeric($value) ? (int)$value : strtotime((string)$value);
        if (!$timestamp) return '';
        $date = (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('Europe/Moscow'));
        $months = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
        return '<time datetime="' . $date->format($withTime ? DATE_ATOM : 'Y-m-d') . '">' . $date->format('j') . ' ' .
            $months[(int)$date->format('n') - 1] . ' ' . $date->format('Y') . ($withTime ? $date->format(', H:i') : '') . '</time>';
    };
    $time = $formatStoryDate($article->get('publishedon'), true);
    $body = $article->getContent();
    if ($media) $body = preg_replace('~^<div class="portal-news__media">.*?</div>~s', '', $body, 1);
    $url = $articleLink($article);
    $relatedQuery = $modx->newQuery('modResource', [
        'parent' => $catalogId, 'template' => $articleTemplate, 'context_key' => 'web',
        'published' => 1, 'deleted' => 0, 'id:!=' => (int)$article->get('id'),
    ]);
    $relatedQuery->sortby('publishedon', 'DESC');
    $relatedQuery->sortby('id', 'DESC');
    $related = '';
    $relatedCount = 0;
    foreach ($modx->getIterator('modResource', $relatedQuery) as $candidate) {
        [$candidateCategory, $candidateMedia] = $metadata($candidate);
        if ($candidateCategory !== $key) continue;
        $thumb = '<span class="portal-news__related-thumb" aria-hidden="true"><i class="far fa-file-alt"></i></span>';
        foreach ($candidateMedia as $file) {
            if ($file['kind'] !== 'photo') continue;
            $thumb = '<img class="portal-news__related-thumb" src="' . $escape(vpoiskWebpUrl($file['url'])) . '" alt="" width="84" height="84" loading="lazy" decoding="async">';
            break;
        }
        $dateMarkup = $formatStoryDate($candidate->get('publishedon'));
        $related .= '<li><a href="' . $escape($articleLink($candidate)) . '">' . $thumb .
            '<span><strong>' . $escape($candidate->get('pagetitle')) . '</strong>' . $dateMarkup . '</span></a></li>';
        if (++$relatedCount === 5) break;
    }
    $relatedPanel = $related ? '<aside class="portal-news__support portal-news__related"><section class="portal-news__panel"><h2>Другие новости</h2><ul>' . $related . '</ul></section></aside>' : '';
    return '<div class="portal-news__story-layout"><article class="portal-news__article" data-news-article>
        <header class="portal-news__story-header">
            <div class="portal-news__story-top">
                <div class="portal-news__story-meta"><span class="portal-news__category" data-category="' . $escape($key) . '">' . $escape($categories[$key] ?? $categories['project']) . '</span>' . $time . '</div>
                <div class="portal-news__story-tools">' . $newsActions($article->get('id'), $url, true) .
                    ($isAdmin ? '<details class="portal-news__story-menu"><summary class="portal-news__bookmark" aria-label="Действия с новостью"><i class="fas fa-ellipsis-h" aria-hidden="true"></i></summary><a href="' . $escape($editUrl($article->get('id'))) . '">Редактировать новость</a></details>' : '') .
                '</div></div>
            <h1>' . $title . '</h1>
        </header>' .
        (trim((string)$body) !== '' ? '<div class="portal-news__body">' . $body . '</div>' : '') .
        $renderMedia($media) .
        $engagement($article) . '</article>' . $relatedPanel . '</div>';
}
// Any editor error returning before the list is rendered must stay out of search.
$modx->setPlaceholder('vpoisk.newsRobots', 'noindex');
$error = '';
$title = $body = $videoUrl = '';
$editing = null;
$existingMedia = [];
$originalBody = $originalContent = '';
$editId = $isAdmin ? filter_var($_POST['edit_id'] ?? $_GET['edit_news'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
if ($editId) {
    $editing = $modx->getObject('modResource', ['id' => $editId, 'parent' => $catalogId, 'template' => $articleTemplate, 'context_key' => 'web', 'deleted' => 0]);
    if ($editing) {
        [$selectedCategory, $existingMedia] = $metadata($editing);
        $videoUrl = $readVideo($editing);
        $existingMedia = array_values(array_filter($existingMedia, static function ($file) use ($videoUrl) {
            return $file['url'] !== $videoUrl;
        }));
        $title = $editing->get('pagetitle');
        $originalContent = preg_replace('~^<div class="portal-news__media">.*?</div>~s', '', $editing->getContent(), 1);
        $originalBody = $plainStory($originalContent);
        $body = $originalBody;
    } else {
        $error = 'Новость для редактирования не найдена.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $input('action') === 'delete_news') {
    $token = $_SESSION['vpoisk_news_token'] ?? '';
    if (!$isAdmin || !$token || !hash_equals($token, $input('token'))) {
        http_response_code(403);
        return '<p role="alert">Удаление недоступно. Обновите страницу и повторите попытку.</p>';
    }
    if ($editing) {
        $editing->set('deleted', 1);
        $editing->set('deletedon', time());
        $editing->set('deletedby', $modx->user->get('id'));
        if ($editing->save()) {
            unset($_SESSION['vpoisk_news_token']);
            $results = [];
            $modx->cacheManager->refresh(['context_settings' => [], 'resource' => [], 'auto_publish' => []], $results);
            try {
                require_once MODX_CORE_PATH . 'components/vpoisk/src/IndexNow.php';
                \Vpoisk\IndexNow::schedule($modx);
            } catch (\Throwable $error) {
                error_log('[IndexNow] Scheduling unavailable');
            }
            $modx->sendRedirect($catalogUrl, ['responseCode' => 'HTTP/1.1 303 See Other']);
            exit;
        }
    }
    $error = 'Не удалось удалить новость.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $input('action') === 'publish_news') {
    if (!$isAdmin) {
        http_response_code(403);
        return '<p class="portal-news__error" role="alert">Публиковать новости могут только администраторы.</p>';
    }
    $title = $input('title');
    // A submitted blank field clears the story. An omitted field on edit keeps it.
    $body = isset($_POST['body']) ? str_replace(["\r\n", "\r"], "\n", $input('body')) : $originalBody;
    if (preg_match('/^[\s\p{Cf}]*$/u', $body)) $body = '';
    $videoUrl = $input('news_video');
    $submittedCategory = $input('category');
    if (isset($categories[$submittedCategory])) $selectedCategory = $submittedCategory;
    $token = $_SESSION['vpoisk_news_token'] ?? '';
    if ($input('edit_id') !== '' && !$editing) {
        $error = 'Новость для редактирования не найдена.';
    } elseif (!$token || !hash_equals($token, $input('token'))) {
        $error = 'Обновите страницу и повторите отправку.';
    } elseif (!isset($categories[$submittedCategory])) {
        $error = 'Выберите категорию новости из списка.';
    } elseif (!preg_match('/[^\s\p{Cf}]/u', $title) || mb_strlen($title) > 160) {
        $error = 'Укажите заголовок длиной до 160 символов.';
    } elseif ((isset($_POST['body']) && !is_string($_POST['body'])) || mb_strlen($body) > 30000) {
        $error = 'Проверьте текст новости. Допустимо до 30 000 символов.';
    } elseif ($videoUrl !== '' && !$validVideoUrl($videoUrl)) {
        $error = 'Введите полную ссылку на видео, начиная с https:// или http://.';
    } elseif (($editing || $videoUrl !== '') && !($videoTv = $modx->getObject('modTemplateVar', ['name' => 'news_video']))) {
        $error = 'Поле для ссылки на видео недоступно.';
    } else {
        $remove = is_array($_POST['remove_media'] ?? null) ? $_POST['remove_media'] : [];
        $media = array_values(array_diff_key($existingMedia, array_flip(array_filter($remove, 'is_string'))));
        $uploadedPaths = [];
        $upload = $_FILES['media'] ?? [];
        $errors = $upload['error'] ?? [];
        if (!is_array($errors) || count(array_filter($errors, static function ($code) { return $code !== UPLOAD_ERR_NO_FILE; })) + count($media) > 5) $error = 'Можно прикрепить до пяти файлов.';
        $formats = [
            'image/jpeg' => ['jpg', 'photo'], 'image/png' => ['png', 'photo'],
            'image/webp' => ['webp', 'photo'], 'image/gif' => ['gif', 'photo'],
            'video/mp4' => ['mp4', 'video'], 'video/webm' => ['webm', 'video'],
            'video/quicktime' => ['mov', 'video'],
        ];
        foreach (is_array($errors) ? $errors : [] as $index => $code) {
            if ($error) break;
            if ($code === UPLOAD_ERR_NO_FILE) continue;
            $tmp = $upload['tmp_name'][$index] ?? '';
            if ($code !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp) || filesize($tmp) > 20 * 1024 * 1024) {
                $error = 'Не удалось загрузить файл. Максимальный размер — 20 МБ с учётом лимитов сервера.';
                break;
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!isset($formats[$mime]) || ($formats[$mime][1] === 'photo' && !@getimagesize($tmp))) {
                $error = 'Выберите изображение JPG, PNG, WebP, GIF или видео MP4, WebM, MOV.';
                break;
            }
            [$extension, $kind] = $formats[$mime];
            $directory = MODX_ASSETS_PATH . 'images/news/';
            if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
                $error = 'Не удалось создать каталог для вложений.';
                break;
            }
            $name = bin2hex(random_bytes(16)) . '.' . $extension;
            if (!move_uploaded_file($tmp, $directory . $name)) {
                $error = 'Не удалось сохранить вложение.';
                break;
            }
            $uploadedPaths[] = $directory . $name;
            $media[] = ['url' => '/assets/images/news/' . $name, 'kind' => $kind, 'alt' => $title];
        }
        if (!$error) {
            $article = $editing ?: $modx->newObject('modResource');
            $now = time();
            $summary = mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 180);
            if (!$editing) {
                $article->fromArray([
                    'class_key' => 'modDocument', 'context_key' => 'web', 'parent' => $catalogId, 'template' => $articleTemplate,
                    'published' => 0, 'publishedon' => $now, 'pub_date' => 0,
                    'publishedby' => $modx->user->get('id'), 'createdon' => $now, 'createdby' => $modx->user->get('id'),
                ]);
            } else {
                $article->set('editedon', $now);
                $article->set('editedby', $modx->user->get('id'));
            }
            $storyHtml = '';
            if ($editing && $body === $originalBody) {
                $storyHtml = $originalContent;
            } elseif ($body !== '') {
                $paragraphs = preg_split('/\R\h*\R/u', $body);
                $storyHtml = implode("\n", array_map(static function ($paragraph) use ($escape) {
                    return '<p>' . nl2br($escape($paragraph), false) . '</p>';
                }, $paragraphs));
            }
            require_once MODX_CORE_PATH . 'components/vpoisk/src/NewsSeo.php';
            [$seoTitle, $seoDescription] = \Vpoisk\NewsSeo::compose($title, $storyHtml);
            $article->fromArray([
                'pagetitle' => $title,
                'longtitle' => $seoTitle,
                'description' => $seoDescription,
                'introtext' => $summary,
            ]);
            $article->setContent($storyHtml);
            $article->setProperties(['category' => $selectedCategory, 'media' => $media], 'vpoisknews');
            require_once MODX_CORE_PATH . 'components/vpoisk/src/NewsUrl.php';
            if (\Vpoisk\NewsUrl::save($modx, $article)) {
                $articleId = (int)$article->get('id');
                $photoTv = $modx->getObject('modTemplateVar', ['name' => 'news_photo']);
                $photos = array_values(array_filter($media, static function ($file) { return $file['kind'] === 'photo'; }));
                if ($photoTv) $photoTv->setValue($articleId, ltrim($photos[0]['url'] ?? '', '/'));
                if (!empty($videoTv)) {
                    $where = ['tmplvarid' => $videoTv->get('id'), 'contentid' => $articleId];
                    $row = $modx->getObject('modTemplateVarResource', $where);
                    if (!$row) {
                        $row = $modx->newObject('modTemplateVarResource');
                        foreach ($where as $key => $value) $row->set($key, $value);
                    }
                    $row->set('value', $videoUrl);
                    if (!$row->save()) {
                        http_response_code(500);
                        return '<p role="alert">Новость сохранена, но записать ссылку на видео не удалось. <a href="' . $escape($editUrl($articleId)) . '">Открыть редактор</a></p>';
                    }
                }
                // NewsArticle::metadata reads this TV before the resource properties.
                if (!$article->setTVValue('news_category', $selectedCategory)) {
                    http_response_code(500);
                    return '<p role="alert">Новость сохранена, но записать категорию не удалось. <a href="' . $escape($editUrl($articleId)) . '">Открыть редактор</a></p>';
                }
                unset($_SESSION['vpoisk_news_token']);
                $results = [];
                $partitions = [
                    'context_settings' => ['contexts' => ['web']],
                    'resource' => ['contexts' => ['web']],
                ];
                $modx->cacheManager->refresh($partitions, $results);
                $uri = $article->get('uri');
                $destination = $article->get('published') ? ($uri ? MODX_BASE_URL . ltrim($uri, '/') : $modx->makeUrl($articleId)) : $editUrl($articleId);
                try {
                    require_once MODX_CORE_PATH . 'components/vpoisk/src/IndexNow.php';
                    \Vpoisk\IndexNow::schedule($modx);
                } catch (\Throwable $error) {
                    error_log('[IndexNow] Scheduling unavailable');
                }
                $modx->sendRedirect($destination, ['responseCode' => 'HTTP/1.1 303 See Other']);
                exit;
            }
            $error = 'Не удалось сохранить новость. Попробуйте ещё раз.';
        }
        foreach ($uploadedPaths as $path) @unlink($path);
    }
}

$html = '';
if ($isAdmin) {
    if (empty($_SESSION['vpoisk_news_token'])) $_SESSION['vpoisk_news_token'] = bin2hex(random_bytes(32));
    $categoryOptions = '';
    foreach ($categories as $key => $label) {
        $categoryOptions .= '<option value="' . $key . '"' . ($key === $selectedCategory ? ' selected' : '') . '>' . $label . '</option>';
    }
    $savedMedia = '';
    foreach ($existingMedia as $index => $file) {
        $savedMedia .= '<div class="portal-news__attachment">' . $renderMedia([$file]) .
            '<label><input type="checkbox" name="remove_media[]" value="' . $index . '"> Убрать вложение</label></div>';
    }
    $html .= '<details class="portal-news__publish"' . (($error || $editing) ? ' open' : '') . '><summary><span>' . ($editing ? 'Редактировать новость' : 'Новая публикация · V-POISK') . '</span><span class="portal-news__publish-toggle"><span class="portal-news__expand-label">Развернуть</span><span class="portal-news__collapse-label">Свернуть</span><i class="fas fa-chevron-down" aria-hidden="true"></i></span></summary>';
    if ($error) $html .= '<p class="portal-news__error" role="alert">' . $escape($error) . '</p>';
    $html .= '<form method="post" enctype="multipart/form-data" action="' . $escape($catalogUrl) . '">
        <input type="hidden" name="action" value="publish_news"><input type="hidden" name="edit_id" value="' . ($editing ? (int)$editId : '') . '">
        <input type="hidden" name="token" value="' . $escape($_SESSION['vpoisk_news_token']) . '">
        <label>Заголовок<input name="title" maxlength="160" value="' . $escape($title) . '" required></label>
        <label>Текст новости (необязательно)<textarea name="body" rows="7" maxlength="30000" placeholder="Для короткой новости достаточно заголовка">' . $escape($body) . '</textarea></label>
        <label>Категория<select name="category">' . $categoryOptions . '</select></label>
        <fieldset class="portal-news__attachments" data-news-uploads><legend>Фото и видео</legend>
            <label class="portal-news__upload-trigger"><i class="fas fa-cloud-upload-alt" aria-hidden="true"></i> Добавить фото или видео
                <input type="file" name="media[]" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" multiple>
            </label>
            <p class="portal-news__upload-hint">До 5 вложений, до 20 МБ каждое.</p>
            <div class="portal-news__attachment-grid">' . $savedMedia . '</div>
            <div class="portal-news__attachment-grid" data-news-upload-preview></div>
        </fieldset>
        <label>Ссылка на видео <input type="url" name="news_video" maxlength="2048" placeholder="https://…" value="' . $escape($videoUrl) . '"></label>
        <div class="portal-news__composer-actions">
            <button type="submit">' . ($editing ? 'Сохранить изменения' : 'Опубликовать') . '</button>
        </div>
    </form>';
    if ($editing) {
        $html .= '<details class="portal-news__delete"><summary>Удалить новость</summary>
            <form method="post" action="' . $escape($editUrl($editId)) . '">
                <input type="hidden" name="action" value="delete_news">
                <input type="hidden" name="edit_id" value="' . (int)$editId . '">
                <input type="hidden" name="token" value="' . $escape($_SESSION['vpoisk_news_token']) . '">
                <p>Публикация будет перемещена в корзину MODX.</p>
                <button type="submit">Подтвердить удаление</button>
            </form></details>';
    }
    $html .= '</details>';
}

$read = static function ($key) {
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
};
$search = mb_substr($read('news_search'), 0, 120);
$category = $read('category');
if (!isset($categories[$category])) $category = '';
$period = $read('period');
$format = $read('format');
if (!in_array($format, ['photo', 'video', 'text'], true)) $format = '';
if (!in_array($period, ['today', 'week', 'month'], true)) $period = '';
$isSaved = $read('view') === 'saved';
$savedIds = [];
if ($isSaved) {
    foreach (explode(',', substr($read('ids'), 0, 3500)) as $id) {
        if (ctype_digit($id)) $savedIds[(int)$id] = (int)$id;
    }
}
$viewParams = $isSaved ? ['view' => 'saved', 'ids' => implode(',', $savedIds)] : [];
$filterParams = $viewParams + array_filter(['news_search' => $search, 'category' => $category, 'period' => $period, 'format' => $format], 'strlen');
$newsUrl = static function (array $params) use ($catalogUrl) {
    return $catalogUrl . ($params ? (strpos($catalogUrl, '?') === false ? '?' : '&') . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
};
$stayingParams = $viewParams;
parse_str((string)parse_url($catalogUrl, PHP_URL_QUERY), $resourceParams);
$stayingParams += $resourceParams;
$filters = '<form class="portal-news__filters" data-news-filters method="get" action="' . $escape($catalogUrl) . '">';
foreach ($stayingParams as $name => $value) {
    $filters .= '<input type="hidden" name="' . $escape($name) . '" value="' . $escape($value) . '">';
}
$filters .= '<input type="hidden" name="category" value="' . $escape($category) . '">
    <div class="portal-news__panel portal-news__navigation"><label class="portal-news__search"><span class="portal-news__sr-only">Поиск по новостям</span><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="10.4" cy="10.4" r="6.9"/><path d="m15.5 15.5 5 5"/></svg><input type="search" name="news_search" value="' . $escape($search) . '" placeholder="Поиск по новостям"></label>
    <nav aria-label="Категории новостей">';
// Each outline is also used for the light fill. Interior strokes stay unfilled.
$categoryLinks = [
    '' => ['Все новости', 'M5 3h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-3a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2Z M5 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-3a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2Z M16 3h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-3a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2Z M16 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-3a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2Z', ''],
    'reports' => [$categories['reports'], 'M11 2.9a2.4 2.4 0 0 1 2 0l6 2.5c.8.3 1.2.9 1.2 1.7v3.5c0 4.9-3.1 8.4-7.3 10.4a2 2 0 0 1-1.8 0c-4.2-2-7.3-5.5-7.3-10.4V7.1c0-.8.4-1.4 1.2-1.7Z', ''],
    'events' => [$categories['events'],
        'M6.5 4.5h11A3.5 3.5 0 0 1 21 8v9.5a3.5 3.5 0 0 1-3.5 3.5h-11A3.5 3.5 0 0 1 3 17.5V8a3.5 3.5 0 0 1 3.5-3.5Z',
        'M8 2.5v4 M16 2.5v4 M3 9.5h18 M7.8 13.5h.3 M12 13.5h.3 M16.2 13.5h.3 M7.8 17h.3 M12 17h.3'],
    'project' => [$categories['project'],
        'M5 3.5h10a2.5 2.5 0 0 1 2.5 2.5v2.5h2A2 2 0 0 1 21.5 10.5V18a2.5 2.5 0 0 1-2.5 2.5H5.5a3 3 0 0 1-3-3V6A2.5 2.5 0 0 1 5 3.5Z',
        'M17.5 8.5v9.7a2.3 2.3 0 0 0 2.3 2.2 M6.5 8H14 M6.5 12H14 M6.5 16h4.5'],
    'useful' => [$categories['useful'],
        'M9 16.5c0-1.7-.6-2.4-1.8-3.7A6.6 6.6 0 1 1 16.8 12.8c-1.2 1.3-1.8 2-1.8 3.7Z',
        'M9.3 19.2h5.4 M10.7 21.7h2.6 M9.1 8.4a3 3 0 0 1 2.7-2.8'],
];
foreach ($categoryLinks as $key => [$label, $outline, $details]) {
    $params = $filterParams;
    if ($key === '') unset($params['category']);
    else $params['category'] = $key;
    $filters .= '<a class="portal-news__category-link' . ($key === $category ? ' is-active' : '') . '" href="' . $escape($newsUrl($params)) . '"' .
        ($key === $category ? ' aria-current="true"' : '') . '>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="' . $outline . '" fill="currentColor" fill-opacity=".11"/>' .
            ($details !== '' ? '<path d="' . $details . '"/>' : '') .
        '</svg>' . $escape($label) . '</a>';
}
// Keep the fields available after either select triggers a GET.
$activeFilterCount = (int)($period !== '') + (int)($format !== '');
$filters .= '</nav></div>
    <details class="portal-news__filter-options feed-filter-panel" id="newsFilterPanel"' . ($activeFilterCount ? ' open' : '') . '>
        <summary><h2>Фильтры' .
            ($activeFilterCount ? '<output class="feed-filter-count" aria-label="Активных фильтров">' . $activeFilterCount . '</output>' : '') .
            '<span class="feed-filter-handle" aria-hidden="true">
                <svg class="feed-filter-tab" width="96" height="24" viewBox="0 0 96 24" fill="currentColor">
                    <path d="M0 1H96C82 1 88 24 68 24H28C8 24 14 1 0 1Z"/>
                </svg>
                <svg class="feed-filter-chevron" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5.5 8.75 12 15.25 18.5 8.75"/>
                </svg>
            </span>
        </h2></summary>
        <div class="feed-filters">
            <label for="newsPeriod">Дата публикации</label>
            <div class="feed-field">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path fill="currentColor" fill-opacity=".11" d="M6.5 4.5h11A3.5 3.5 0 0 1 21 8v9.5a3.5 3.5 0 0 1-3.5 3.5h-11A3.5 3.5 0 0 1 3 17.5V8a3.5 3.5 0 0 1 3.5-3.5Z"/><path d="M8 2.5v4 M16 2.5v4 M3 9.5h18 M7.8 13.5h.3 M12 13.5h.3 M16.2 13.5h.3 M7.8 17h.3 M12 17h.3"/></svg>
                <select id="newsPeriod" name="period">';
foreach (['' => 'За всё время', 'today' => 'Сегодня', 'week' => 'За неделю', 'month' => 'За месяц'] as $key => $label) {
    $filters .= '<option value="' . $key . '"' . ($key === $period ? ' selected' : '') . '>' . $label . '</option>';
}
$filters .= '</select></div>
            <label for="newsFormat">Формат</label>
            <div class="feed-field">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3.5" fill="currentColor" fill-opacity=".11"/><circle cx="9" cy="9.5" r="1.6"/><path d="m3.5 17 3.1-2.9a2 2 0 0 1 2.8 0l1.4 1.3 4.7-4.6a2 2 0 0 1 2.8 0l2.7 2.7"/></svg>
                <select id="newsFormat" name="format">';
foreach (['' => 'Все форматы', 'photo' => 'С фотографиями', 'video' => 'С видео', 'text' => 'Только текст'] as $key => $label) {
    $filters .= '<option value="' . $key . '"' . ($key === $format ? ' selected' : '') . '>' . $label . '</option>';
}
$filters .= '</select></div>
            <button type="submit" data-news-apply>Применить фильтры</button>
            <a class="portal-news__reset feed-reset" href="' . $escape($newsUrl($viewParams)) . '"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="currentColor" fill-opacity=".11" stroke="none"/><path d="M3.6 9A9 9 0 1 1 4 16.2 M3.4 4.5v3.3A1.2 1.2 0 0 0 4.6 9h3.3"/></svg> Сбросить фильтры</a>
        </div>
    </details></form>';
$conditions = ['parent' => $catalogId, 'template' => $articleTemplate, 'context_key' => 'web', 'published' => 1, 'deleted' => 0];
if ($isSaved) $conditions['id:IN'] = $savedIds ? array_values($savedIds) : [0];
if ($period) {
    $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
    if ($period === 'week') $today = $today->modify('-6 days');
    if ($period === 'month') $today = $today->modify('-29 days');
    $conditions['publishedon:>='] = $today->getTimestamp();
}
$query = $modx->newQuery('modResource', $conditions);
$query->select('id, pagetitle, content, uri, publishedon, properties');
$query->sortby('publishedon', 'DESC');
$query->sortby('id', 'DESC');
$articles = [];
foreach ($modx->getIterator('modResource', $query) as $article) {
    [$key, $media] = $metadata($article);
    if ($category && $category !== $key) continue;
    if ($search !== '') {
        $plain = $plainStory($article->getContent());
        if (mb_stripos($article->get('pagetitle') . ' ' . preg_replace('/\s+/u', ' ', $plain), $search) === false) continue;
    }
    if ($format === 'text' && $media) continue;
    if (in_array($format, ['photo', 'video'], true) && !in_array($format, array_map(static function ($file) { return $file['kind'] === 'video-link' ? 'video' : $file['kind']; }, $media), true)) continue;
    $articles[] = [$article, $key, $media];
}
// The mobile sheet previews the same filtered set as the feed, before pagination.
$total = count($articles);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_SERVER['HTTP_X_VPOISK_NEWS'] ?? '') === 'count') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['count' => $total]);
    exit;
}
$limit = 3;
$pages = max(1, (int)ceil($total / $limit));
$page = min($pages, max(1, (int)$read('page')));
require_once MODX_CORE_PATH . 'components/vpoisk/src/Canonical.php';
// Decide once per request, using the filtered list before pagination.
$personal = $isSaved || $search !== '' || $read('edit_news') !== '' || (bool)$editing;
$indexable = !$personal && $period === '' && $format === ''
    && ($category === '' || !empty($articles));
$modx->setPlaceholder('vpoisk.newsRobots', $indexable ? 'index' : 'noindex');
$modx->setPlaceholder('vpoisk.canonicalTags', \Vpoisk\Canonical::newsFeed(
    (string)$modx->resource->get('uri'), $category, $period, $format, $page, $personal, $indexable
));
$cards = '';
if (!$articles) $cards .= '<p class="portal-news__empty">' . ($isSaved ? 'Сохранённых новостей не найдено.' : 'Новости не найдены.') . '</p>';
foreach (array_slice($articles, ($page - 1) * $limit, $limit) as [$article, $key, $media]) {
    $id = (int)$article->get('id');
    $uri = $article->get('uri');
    $url = $uri ? MODX_BASE_URL . ltrim($uri, '/') : $modx->makeUrl($id);
    $date = $article->get('publishedon');
    $timestamp = is_numeric($date) ? (int)$date : strtotime((string)$date);
    $cards .= '<article class="portal-news__card" data-news-id="' . $id . '">
        <div class="portal-news__card-header">
            <img src="/assets/images/logo.png" alt="" width="42" height="42" loading="lazy">
            <div class="portal-news__card-meta"><div class="portal-news__publisher-meta"><strong>V-POISK</strong>';
    if ($timestamp) $cards .= '<time class="portal-news__byline" datetime="' . date('Y-m-d', $timestamp) . '">' . date('d.m.Y', $timestamp) . '</time>';
    $cards .= '</div><span class="portal-news__category">' . $escape($categories[$key] ?? $categories['project']) . '</span></div>' .
        $newsActions($id, $url) . '</div>';
    if ($isAdmin) $cards .= '<a class="portal-news__edit" href="' . $escape($editUrl($id)) . '"><i class="fas fa-edit" aria-hidden="true"></i> Редактировать</a>';
    $cards .= '<h2><a href="' . $escape($url) . '">' . $escape($article->get('pagetitle')) . '</a></h2>';
    if ($media) {
        $preview = array_slice($media, 0, 1);
        foreach (array_slice($media, 1) as $file) {
            if ($file['kind'] === 'video-link' || ($file['kind'] === 'video' && preg_match('~^https?://~i', $file['url']))) {
                $preview[] = $file;
                break;
            }
        }
        $cards .= $renderMedia($preview);
    }
    $body = preg_replace('~^<div class="portal-news__media">.*?</div>~s', '', $article->getContent(), 1);
    if (trim($body) !== '') {
        $cards .= '<div class="portal-news__story" data-news-story>
            <div class="portal-news__body" id="news-text-' . $id . '">' . $body . '</div>
            <button type="button" class="portal-news__toggle" aria-controls="news-text-' . $id . '" aria-expanded="true" hidden>Свернуть</button>
        </div>';
    }
    $cards .= $engagement($article) . '</article>';
}
$nextUrl = $page < $pages ? $newsUrl($filterParams + ['page' => $page + 1]) : '';
if (($_SERVER['HTTP_X_VPOISK_NEWS'] ?? '') === 'more') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['html' => $cards, 'next' => $nextUrl], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$html .= '<div class="portal-news__grid" data-news-results data-news-total="' . $total . '">' . $cards . '</div>';
if ($nextUrl) {
    $html .= '<div class="portal-news__pagination"><a class="portal-news__more" data-news-more href="' . $escape($nextUrl) . '">Показать ещё</a><div class="feed-loader" data-news-loader role="status" hidden><div class="loader-spinner" aria-hidden="true"></div><p>Загрузка публикаций…</p></div><p class="feed-feedback" data-news-end role="status" hidden>Вы просмотрели все публикации</p><p role="status" data-news-status></p></div>';
}
elseif ($articles) { $html .= '<p class="feed-feedback">Вы просмотрели все публикации</p>'; }
$feedbackUrl = $modx->makeUrl(262, '', ['topic' => 'news']);
return '<div class="portal-news__layout">' . $filters . '<section aria-label="Публикации">' . $html . '</section>
    <aside class="portal-news__support">
    <section class="portal-news__panel"><h2>Есть новость?</h2><p>Расскажите о событии или поделитесь полезной информацией.</p><a class="portal-news__suggest" href="' . $escape($feedbackUrl) . '">Предложить новость</a></section>
    <section class="portal-news__panel portal-news__about"><span class="portal-news__about-icon"><i class="fas fa-users" aria-hidden="true"></i></span>
    <h2>О новостной ленте</h2><p>Важные события, новости поиска и полезная информация для близких.</p>
    <button class="portal-news__about-open" type="button" data-news-about>Подробнее <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
    </section></aside>
' . $aboutDialog . '</div>';