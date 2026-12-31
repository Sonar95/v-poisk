<?php
require_once MODX_CORE_PATH . 'components/vpoisk/src/ReportVisibility.php';
/**
 * Shared initial/AJAX feed query, included by the existing ProfileHandler snippet.
 * Initial mode sets feed.html, feed.has_more and feed.regions placeholders.
 */
require_once MODX_ASSETS_PATH . 'theme/snippet/ReportPhotos.php';
$initial = $modx->getOption('mode', $scriptProperties, 'initial') === 'initial';
$input = $initial ? array() : $_POST;
$read = function ($key, $fallback = '') use ($input) {
    return isset($input[$key]) && is_scalar($input[$key]) ? trim((string)$input[$key]) : $fallback;
};
$escape = function ($value) {
    // Keep user-entered text from becoming HTML or MODX tags.
    return str_replace(array('[', ']', chr(96)), array('&#91;', '&#93;', '&#96;'),
        htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'));
};
$emptyHtml = '<div class="feed-empty"><i class="fas fa-search" aria-hidden="true"></i><h2>Публикаций не найдено</h2><p>Попробуйте изменить запрос или сбросить фильтры.</p></div>';
try {
    $page = max(0, min(100000, (int)$read('page', '0')));
    $limit = 12;
    $requestedType = $read('type', 'all');
    $type = in_array($requestedType, array('all', 'my', 'saved'), true) ? $requestedType : 'all';
    $savedIds = array();
    if ($type === 'saved') {
        foreach (explode(',', mb_substr($read('saved'), 0, 5000, 'UTF-8')) as $savedId) {
            if (ctype_digit($savedId) && (int)$savedId > 0) $savedIds[(int)$savedId] = (int)$savedId;
            if (count($savedIds) >= 500) break;
        }
        $savedIds = array_values($savedIds);
    }
    $category = $read('category', 'all');
    if (!in_array($category, array('all', 'svo', 'children', 'civilian', 'found'), true)) $category = 'all';
    $search = mb_substr($read('search'), 0, 120, 'UTF-8');
    $regionInput = isset($input['regions']) && is_array($input['regions']) ? $input['regions'] : array($read('region'));
    $selectedRegions = array();
    foreach (array_slice($regionInput, 0, 200) as $regionValue) {
        if (!is_string($regionValue)) continue;
        $regionValue = mb_substr(trim($regionValue), 0, 200, 'UTF-8');
        if ($regionValue !== '') $selectedRegions[] = $regionValue;
    }
    $selectedRegions = array_values(array_unique($selectedRegions));
    $date = $read('date');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) $date = '';

    $roots = array('svo' => 5, 'children' => 6, 'civilian' => 25);
    $labels = array('svo' => 'СВО', 'children' => 'Дети', 'civilian' => 'Гражданские');
    $parents = array();
    $categoryByParent = array();
    // getChildIds uses the context resource map, which can miss newly created month folders.
    // Read the current hierarchy once, without relying on the cached context map.
    $treeQuery = $modx->newQuery('modResource');
    $treeQuery->where(array('deleted' => 0, 'context_key' => $modx->context->key));
    $treeQuery->select('id, parent');
    if (!$treeQuery->prepare() || !$treeQuery->stmt->execute()) {
        throw new RuntimeException('Cannot load feed resource hierarchy');
    }
    $childrenByParent = array();
    foreach ($treeQuery->stmt->fetchAll(PDO::FETCH_ASSOC) as $node) {
        $childrenByParent[(int)$node['parent']][] = (int)$node['id'];
    }
    foreach ($roots as $key => $root) {
        $seen = array($root => true);
        $frontier = array($root);
        for ($depth = 0; $depth < 10 && $frontier; $depth++) {
            $next = array();
            foreach ($frontier as $parentId) {
                foreach (isset($childrenByParent[$parentId]) ? $childrenByParent[$parentId] : array() as $childId) {
                    if (isset($seen[$childId])) continue;
                    $seen[$childId] = true;
                    $next[] = $childId;
                }
            }
            $frontier = $next;
        }
        $parents[$key] = array_keys($seen);
        foreach ($parents[$key] as $parentId) $categoryByParent[(int)$parentId] = $key;
    }
    $allParents = array_keys($categoryByParent);
    $base = array(
        'parent:IN' => $allParents,
        'deleted' => 0, 'published' => 1, 'hidemenu' => 0, 'isfolder' => 0,
        'template' => 2, 'class_key' => 'modDocument', 'context_key' => $modx->context->key
    );
    $names = array('photo', 'full_name', 'call_sign', 'missing_date', 'missing_since_date',
        'direction', 'city', 'location', 'military_unit', 'description_full', 'features', 'search_status');
    for ($slot = 2; $slot <= 12; $slot++) $names[] = 'photo_' . $slot;
    $tvIds = array();
    $defaults = array();
    foreach ($modx->getCollection('modTemplateVar', array('name:IN' => $names)) as $tv) {
        $tvIds[$tv->get('name')] = (int)$tv->get('id');
        $defaults[$tv->get('name')] = (string)$tv->get('default_text');
    }
    $tvTable = $modx->getTableName('modTemplateVarResource');
    $tvExists = function ($fields, $test, $resourceAlias = 'modResource') use ($tvIds, $tvTable) {
        $ids = array();
        foreach ($fields as $field) if (isset($tvIds[$field])) $ids[] = $tvIds[$field];
        if (!$ids) return '1 = 0';
        return 'EXISTS (SELECT 1 FROM ' . $tvTable . ' AS feed_tv WHERE feed_tv.contentid = '
            . $resourceAlias . '.id AND feed_tv.tmplvarid IN (' . implode(',', $ids) . ') AND ' . $test . ')';
    };
    $like = function ($value) use ($modx) {
        return $modx->quote('%' . str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $value) . '%') . " ESCAPE '!'";
    };
    $query = $modx->newQuery('modResource');
    $query->where($base);
    if (isset($parents[$category])) $query->where(array('parent:IN' => $parents[$category]));
    if ($type === 'saved') $query->where($savedIds ? array('id:IN' => $savedIds) : '1 = 0');
    $publicStatuses = \Vpoisk\ReportVisibility::PUBLIC_STATUSES;
    $statusSet = function ($statuses) use ($modx) {
        if (!$statuses) return '1=0';
        $quoted = array_map(function ($value) use ($modx) { return $modx->quote($value); }, $statuses);
        return 'BINARY feed_tv.value IN (' . implode(',', $quoted) . ')';
    };
    $statuses = ($type === 'saved' && $category === 'all')
        ? $publicStatuses : array_intersect($publicStatuses, [$category === 'found' ? 'found' : 'searching']);
    $query->where($tvExists(['search_status'], $statusSet($statuses)));
    if ($type === 'my') {
        $userId = $modx->user && $modx->user->isAuthenticated($modx->context->key) ? (int)$modx->user->get('id') : 0;
        // An anonymous request for "my" must never fall back to the public feed.
        $query->where($userId ? array('createdby' => $userId) : '1 = 0');
    }
    if ($search !== '') {
        $pattern = $like($search);
        $query->where('(modResource.pagetitle LIKE ' . $pattern . ' OR '
            . $tvExists(array('full_name', 'call_sign', 'direction', 'city', 'location', 'military_unit'), 'feed_tv.value LIKE ' . $pattern) . ')');
    }
    if ($selectedRegions) {
        $quotedRegions = array();
        foreach ($selectedRegions as $regionValue) $quotedRegions[] = $modx->quote($regionValue);
        $query->where($tvExists(array('direction', 'city', 'location'), 'feed_tv.value IN (' . implode(',', $quotedRegions) . ')'));
    }
    if ($date !== '') $query->where($tvExists(array('missing_date', 'missing_since_date'), 'feed_tv.value LIKE ' . $modx->quote($date . '%')));
    $query->sortby('publishedon', 'DESC');
    $query->sortby('id', 'DESC');
    $query->limit($limit + 1, $page * $limit);
    $resources = array_values($modx->getCollection('modResource', $query));
    $hasMore = count($resources) > $limit;
    $resources = array_slice($resources, 0, $limit);

    // Fetch the page's TV values together, rather than querying each field of each card.
    $values = array();
    $ids = array();
    foreach ($resources as $resource) $ids[] = (int)$resource->get('id');
    $nameById = array_flip($tvIds);
    if ($ids && $tvIds) {
        foreach ($modx->getCollection('modTemplateVarResource', array('contentid:IN' => $ids, 'tmplvarid:IN' => array_values($tvIds))) as $value) {
            $values[(int)$value->get('contentid')][$nameById[(int)$value->get('tmplvarid')]] = $value->get('value');
        }
    }
    $html = '';
    foreach ($resources as $index => $resource) {
        $id = (int)$resource->get('id');
        $tv = array_merge($defaults, isset($values[$id]) ? $values[$id] : array());
        $value = function ($key) use ($tv) { return isset($tv[$key]) ? trim((string)$tv[$key]) : ''; };
        $status = $tv['search_status'] ?? null;
        if (!\Vpoisk\ReportVisibility::isPublic($status, $resource->get('published'), $resource->get('deleted'))) continue;
        $kind = isset($categoryByParent[(int)$resource->get('parent')]) ? $categoryByParent[(int)$resource->get('parent')] : 'civilian';
        $photoPaths = reportPhotoList($id, $value('photo'), $modx, $tv);
        $photoUrls = array_map('reportPhotoUrl', $photoPaths);
        if (!$photoUrls) $photoUrls[] = $modx->getOption('assets_url') . 'images/i1.webp';
        $photo = $photoUrls[0];
        $galleryControls = count($photoUrls) > 1
            ? '<button type="button" class="feed-gallery__arrow feed-gallery__arrow--prev" data-feed-gallery-prev aria-label="Предыдущее фото"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>'
                . '<button type="button" class="feed-gallery__arrow feed-gallery__arrow--next" data-feed-gallery-next aria-label="Следующее фото"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>'
                . '<span class="feed-gallery__count">1 / ' . count($photoUrls) . '</span>'
            : '';
        $missing = $value('missing_date') ?: $value('missing_since_date');
        $timestamp = $missing !== '' ? strtotime($missing) : false;
        $description = strip_tags($value('description_full') ?: $value('features'));
        if (mb_strlen($description, 'UTF-8') > 240) $description = mb_substr($description, 0, 240, 'UTF-8') . '…';
        $publishedValue = (string)$resource->get('publishedon');
        $published = ctype_digit($publishedValue) && strlen($publishedValue) >= 10
            ? (int)$publishedValue
            : strtotime($publishedValue);

        // Build the link from resource fields already stored in the database.
        // A nested [[~[[+id]]]] tag can stay empty for a newly created resource
        // until MODX refreshes its resource/URI cache.
        $resourceUri = trim((string)$resource->get('uri'));
        if ($resourceUri !== '') {
            $resourceUrl = MODX_BASE_URL . ltrim($resourceUri, '/');
        } else {
            $alias = trim((string)$resource->get('alias'));
            $parentUri = '';
            $parentId = (int)$resource->get('parent');
            if ($parentId > 0) {
                $parentResource = $modx->getObject('modResource', $parentId);
                if ($parentResource) {
                    $parentUri = trim((string)$parentResource->get('uri'), '/');
                }
            }
            $resourceUrl = $alias !== ''
                ? MODX_BASE_URL . ($parentUri !== '' ? $parentUri . '/' : '') . $alias . '/'
                : MODX_BASE_URL . 'index.php?id=' . $id;
        }

        $props = array(
            'id' => $id, 'createdby' => (int)$resource->get('createdby'),
            'feed.url' => $escape($resourceUrl),
            'feed.name' => $escape($value('full_name') ?: $resource->get('pagetitle')),
            'feed.photo' => $escape($photo),
            'feed.photo_loading' => $initial && $index === 0 ? 'eager' : 'lazy',
            'feed.photos_json' => $escape(json_encode($photoUrls, JSON_UNESCAPED_SLASHES)),
            'feed.gallery_controls' => $galleryControls,
            'feed.category_class' => $kind, 'feed.category_name' => $labels[$kind],
            'feed.found' => $status === 'found' ? '1' : '',
            'feed.published' => $published ? date('d.m.Y в H:i', $published) : '',
            'feed.published_iso' => $published ? date('c', $published) : '',
            'feed.call_sign' => $escape($value('call_sign')),
            'feed.missing_date' => $timestamp ? date('d.m.Y', $timestamp) : '',
            'feed.region' => $escape($value('direction') ?: ($value('city') ?: $value('location'))),
            'feed.military_unit' => $escape($value('military_unit')),
            'feed.description' => $escape($description)
        );
        $html .= $modx->getChunk('tpl_feed_item', $props);
    }
    if ($initial) {
        require_once MODX_ASSETS_PATH . 'theme/snippet/MissingDirections.php';
        $regions = array();
        $seenRegions = array();
        foreach (getMissingDirections($modx) as $direction) {
            $seenRegions[mb_strtolower($direction, 'UTF-8')] = true;
            $regions[] = '<option value="' . $escape($direction) . '">' . $escape($direction) . '</option>';
        }
        $regionTvIds = array();
        if (isset($tvIds['city'])) $regionTvIds[] = $tvIds['city'];
        if ($regionTvIds && $allParents) {
            $regionQuery = $modx->newQuery('modTemplateVarResource');
            $regionQuery->innerJoin('modResource', 'Resource', 'Resource.id = modTemplateVarResource.contentid');
            $regionBase = array();
            foreach ($base as $key => $value) $regionBase['Resource.' . $key] = $value;
            $regionQuery->where($regionBase);
            $regionQuery->where(array('modTemplateVarResource.tmplvarid:IN' => $regionTvIds, 'modTemplateVarResource.value:!=' => ''));
            $regionQuery->where($tvExists(array('search_status'), $statusSet($publicStatuses), 'Resource'));
            $regionQuery->select('DISTINCT modTemplateVarResource.value');
            $regionQuery->sortby('modTemplateVarResource.value', 'ASC');
            if ($regionQuery->prepare() && $regionQuery->stmt->execute()) {
                foreach ($regionQuery->stmt->fetchAll(PDO::FETCH_COLUMN) as $regionValue) {
                    $regionValue = trim((string)$regionValue);
                    if ($regionValue === '') continue;
                    $regionKey = mb_strtolower($regionValue, 'UTF-8');
                    if (isset($seenRegions[$regionKey])) continue;
                    $seenRegions[$regionKey] = true;
                    $regions[] = '<option value="' . $escape($regionValue) . '">' . $escape($regionValue) . '</option>';
                }
            }
        }
        return '<template id="feedInitialState" data-has-more="' . ($hasMore ? '1' : '0') . '">'
            . implode('', $regions) . '</template>' . ($html ?: $emptyHtml);
    }
    return json_encode(array('success' => true, 'html' => $html, 'has_more' => $hasMore, 'page' => $page, 'count' => count($resources)));
} catch (Exception $e) {
    $modx->log(modX::LOG_LEVEL_ERROR, '[FeedResources] ' . $e->getMessage());
    if ($initial) {
        return '<template id="feedInitialState" data-has-more="0"></template>'
            . '<div class="feed-empty"><p>Не удалось загрузить публикации. Обновите страницу.</p></div>';
    }
    return json_encode(array('success' => false, 'message' => 'Не удалось загрузить публикации'));
}
