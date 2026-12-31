<?php
require dirname(__DIR__, 2) . '/config.core.php';
require MODX_CORE_PATH . 'model/modx/modx.class.php';
$modx = new modX(); $modx->initialize('web');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function resetReply($ok, $message) { echo json_encode(['success'=>$ok,'message'=>$message], JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'xmlhttprequest') { http_response_code(405); resetReply(false,'Недопустимый запрос'); }
function resetInput($name) { return isset($_POST[$name]) && is_string($_POST[$name]) ? $_POST[$name] : ''; }
// Serialize token consumption and rate-limit updates across sessions.
$lock = fopen(MODX_CORE_PATH . 'cache/vpoisk-password-reset.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) resetReply(false,'Сервис временно недоступен');
register_shutdown_function(function() use ($lock) { flock($lock, LOCK_UN); fclose($lock); });
function resetTrace($email, $stage) {
    global $modx;
    $entry = ['stage'=>$stage, 'time'=>time()];
    $modx->cacheManager->set('vpoisk-reset/attempt/' . hash('sha256', strtolower($email)), $entry, 86400);
}
try {
$action = resetInput('action');
if ($action === 'request') {
    $email = trim(resetInput('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>254) resetReply(false,'Введите корректный email');
    resetTrace($email, 'received');
    $generic = 'Если этот email зарегистрирован, на него отправлена ссылка. Проверьте входящие и папку «Спам».';
    $ipKey='vpoisk-reset/rate-ip/'.hash('sha256',$_SERVER['REMOTE_ADDR'] ?? '');
    $emailKey='vpoisk-reset/rate-email/'.hash('sha256',strtolower($email));
    $rate=$modx->cacheManager->get($ipKey);
    if (!is_array($rate) || $rate['until']<time()) $rate=['count'=>0,'until'=>time()+3600];
    if ($rate['count']>=10 || $modx->cacheManager->get($emailKey)) { resetTrace($email, 'rate_limited'); resetReply(true,$generic); }
    $rate['count']++;
    $modx->cacheManager->set($ipKey,$rate,3600);
    $emailCooldown = 1;
    $modx->cacheManager->set($emailKey,$emailCooldown,120);
    $profiles=$modx->getCollection('modUserProfile',['email'=>$email]);
    $links = [];
    $tokenKeys = [];
    $recipient = null;
    foreach ($profiles as $profile) {
        $user = $modx->getObject('modUser', $profile->get('internalKey'));
        if (!$user || !$user->get('active') || $profile->get('blocked')) continue;
        $token = bin2hex(random_bytes(32));
        $key = 'vpoisk-reset/token/' . hash('sha256', $token);
        $record = ['user'=>(int)$user->get('id'), 'expires'=>time()+1800, 'password'=>hash('sha256',$user->get('password'))];
        if (!$modx->cacheManager->set($key, $record, 1800)) {
            foreach ($tokenKeys as $tokenKey) $modx->cacheManager->delete($tokenKey);
            resetReply(false, 'Сервис временно недоступен');
        }
        $tokenKeys[] = $key;
        $recipient = $user;
        $username = htmlspecialchars($user->get('username'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $links[] = '<li>Аккаунт <strong>' . $username . '</strong>: <a href="https://v-poisk.ru/#reset-password=' . $token . '">Задать новый пароль</a></li>';
    }
    if (!$recipient) { resetTrace($email, 'no_eligible_account'); resetReply(true, $generic); }
    $body = '<p>Вы запросили восстановление пароля на V-POISK.</p><p>Выберите нужный аккаунт:</p><ul>' . implode('', $links) . '</ul><p>Ссылки действуют 30 минут. Если вы не отправляли запрос, просто проигнорируйте письмо.</p>';
    try {
        resetTrace($email, 'sending');
        $sent = $recipient->sendEmail($body, ['subject'=>'Восстановление пароля — V-POISK', 'from'=>$modx->getOption('emailsender'), 'sender'=>$modx->getOption('emailsender'), 'fromName'=>'V-POISK', 'html'=>true]);
    } catch (\Throwable $error) {
        foreach ($tokenKeys as $tokenKey) $modx->cacheManager->delete($tokenKey);
        $modx->cacheManager->delete($emailKey);
        throw $error;
    }
    resetTrace($email, $sent ? 'accepted' : 'failed');
    // A successful mail() result means acceptance by the local mail service, not delivery.
    $delivery = ['accepted'=>(bool)$sent, 'time'=>time(), 'accounts'=>count($links), 'transport'=>$modx->getOption('mail_use_smtp') ? 'smtp' : 'sendmail'];
    $modx->cacheManager->set('vpoisk-reset/delivery/' . hash('sha256', strtolower($email)), $delivery, 86400);
    if (!$sent) {
        foreach ($tokenKeys as $tokenKey) $modx->cacheManager->delete($tokenKey);
        $modx->cacheManager->delete($emailKey);
        $modx->log(modX::LOG_LEVEL_ERROR, '[PasswordReset] Reset email could not be sent');
        resetReply(false, 'Не удалось отправить письмо. Попробуйте позже.');
    }
    resetReply(true,$generic);
}
if ($action === 'reset') {
    $token=resetInput('token'); $password=resetInput('password'); $confirm=resetInput('password_confirm');
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) resetReply(false,'Ссылка недействительна. Запросите новую.');
    if (mb_strlen($password,'UTF-8')<8 || strlen($password)>1024) resetReply(false,'Пароль должен содержать от 8 символов');
    if ($password!==$confirm) resetReply(false,'Пароли не совпадают');
    $key='vpoisk-reset/token/'.hash('sha256',$token); $record=$modx->cacheManager->get($key);
    if (!is_array($record) || $record['expires']<time()) resetReply(false,'Ссылка истекла или уже использована. Запросите новую.');
    $user=$modx->getObject('modUser',(int)$record['user']); $profile=$user?$user->getOne('Profile'):null;
    if (!$user || !$profile || !$user->get('active') || $profile->get('blocked') || !hash_equals($record['password'],hash('sha256',$user->get('password')))) resetReply(false,'Ссылка недействительна. Запросите новую.');
    $user->set('password',$password);
    if (!$user->save()) resetReply(false,'Не удалось сохранить пароль. Повторите попытку.');
    $modx->cacheManager->delete($key);
    resetReply(true,'Пароль изменён. Теперь можно войти с новым паролем.');
}
resetReply(false,'Недопустимый запрос');

} catch (\Throwable $error) {
    $modx->log(modX::LOG_LEVEL_ERROR, '[PasswordReset] ' . get_class($error) . ': ' . $error->getMessage());
    http_response_code(500);
    resetReply(false, 'Не удалось выполнить восстановление пароля. Попробуйте позже.');
}