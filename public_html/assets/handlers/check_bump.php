
<?php
// /assets/handlers/check_bump.php
require_once dirname(dirname(dirname(__FILE__))) . '/config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');

header('Content-Type: application/json');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$id) {
    echo json_encode(['can_bump' => false, 'bump_time' => '']);
    exit;
}

$resource = $modx->getObject('modResource', $id);
if (!$resource) {
    echo json_encode(['can_bump' => false, 'bump_time' => '']);
    exit;
}

$publishedon = $resource->get('publishedon');
if (empty($publishedon) || $publishedon == '0000-00-00 00:00:00') {
    $publishedon = $resource->get('createdon');
}

$now = time();
$publishedTimestamp = strtotime($publishedon);
$hoursPassed = ($now - $publishedTimestamp) / 3600;

$canBump = ($hoursPassed >= 72) ? true : false;

$bumpTimeText = '';
if (!$canBump) {
    $hoursLeft = ceil(72 - $hoursPassed);
    $daysLeft = floor($hoursLeft / 24);
    $hoursLeftRemain = $hoursLeft % 24;
    $bumpTimeText = '';
    if ($daysLeft > 0) {
        $bumpTimeText .= $daysLeft . 'д. ';
    }
    $bumpTimeText .= $hoursLeftRemain . 'ч.';
}

echo json_encode([
    'can_bump' => $canBump,
    'bump_time' => $bumpTimeText
]);
exit;