<?php
use MODX\Revolution\Mail\modMail;
use MODX\Revolution\Mail\modPHPMailer;

require dirname(__DIR__, 2) . '/config.core.php';
require MODX_CORE_PATH . 'model/modx/modx.class.php';
$modx = new modX();
$modx->initialize('web');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function feedbackReply(bool $success, string $message, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => $success, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    feedbackReply(false, 'Форма временно недоступна.', 503);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $code = (string)random_int(10000, 99999);
    $_SESSION['feedback_captcha'] = ['code' => $code, 'expires' => time() + 600];
    session_write_close();

    $image = imagecreatetruecolor(136, 46);
    $background = imagecolorallocate($image, 232, 241, 250);
    $noise = imagecolorallocate($image, 154, 179, 209);
    $ink = imagecolorallocate($image, 17, 47, 91);
    imagefill($image, 0, 0, $background);
    for ($i = 0; $i < 9; $i++) {
        imageline($image, random_int(0, 135), random_int(0, 45), random_int(0, 135), random_int(0, 45), $noise);
    }
    for ($i = 0; $i < 5; $i++) {
        imagestring($image, 5, 15 + $i * 23 + random_int(0, 4), random_int(9, 22), $code[$i], $ink);
    }
    header('Content-Type: image/png');
    imagepng($image);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    feedbackReply(false, 'Метод не поддерживается.', 405);
}

function feedbackInput(string $key): string {
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

$challenge = $_SESSION['feedback_captcha'] ?? null;
unset($_SESSION['feedback_captcha']);
if ((int)($_SESSION['feedback_next_send'] ?? 0) > time()) {
    feedbackReply(false, 'Подождите минуту перед повторной отправкой.', 429);
}
if (!is_array($challenge) || $challenge['expires'] < time() || !hash_equals($challenge['code'], feedbackInput('captcha'))) {
    feedbackReply(false, 'Код с картинки неверен или устарел. Введите новый код.', 422);
}

$topics = [
    'card' => 'Публикация или исправление карточки',
    'found' => 'Передать сведения о человеке',
    'technical' => 'Проблема со входом в аккаунт',
    'news' => 'Предложить новость',
    'cooperation' => 'Предложение о сотрудничестве',
    'other' => 'Другое обращение',
];
$name = feedbackInput('name');
$email = feedbackInput('email');
$message = feedbackInput('message');
$topic = $topics[feedbackInput('topic')] ?? null;
if ($name === '' || mb_strlen($name) > 100 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || !$topic || $message === '' || mb_strlen($message) > 5000 || feedbackInput('consent') !== '1') {
    feedbackReply(false, 'Проверьте поля формы и согласие на обработку данных.', 422);
}

$file = $_FILES['attachment'] ?? null;
$attachment = null;
if ($file && ($file['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
    $tmp = $file['tmp_name'] ?? null;
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
        || filesize($tmp) > 5 * 1024 * 1024) {
        feedbackReply(false, 'Не удалось принять файл. Максимальный размер — 5 МБ.', 422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $extensions = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp', 'application/pdf'=>'pdf'];
    if (!isset($extensions[$mime])) {
        feedbackReply(false, 'Прикрепите файл JPG, PNG, WebP или PDF.', 422);
    }
    $attachment = [$tmp, 'attachment.' . $extensions[$mime], $mime];
}
$_SESSION['feedback_next_send'] = time() + 60;
session_write_close();

try {
    $service = $modx->getService('mail', modPHPMailer::class);
    if (!$service) throw new RuntimeException('Mail service unavailable');
    $service->set(modMail::MAIL_FROM, $modx->getOption('emailsender'));
    $service->set(modMail::MAIL_FROM_NAME, 'V-POISK');
    $service->set(modMail::MAIL_SUBJECT, 'Обратная связь: ' . $topic);
    $service->set(modMail::MAIL_BODY, "Имя: $name\nПочта: $email\nТема: $topic\n\n$message");
    $service->address('to', 'support@v-poisk.ru');
    $service->address('reply-to', $email);
    $service->setHTML(false);
    if ($attachment) {
        $service->mailer->addAttachment($attachment[0], $attachment[1], 'base64', $attachment[2]);
    }
    if (!$service->send()) throw new RuntimeException('Mail transport rejected the message');
} catch (Throwable $error) {
    $modx->log(modX::LOG_LEVEL_ERROR, '[Feedback] Could not send feedback message');
    feedbackReply(false, 'Не удалось отправить сообщение. Попробуйте позже или напишите на указанную почту.', 503);
}
feedbackReply(true, 'Сообщение отправлено. Ответ придёт на указанную почту.');