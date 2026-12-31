<?php
// Сниппет AuthHandler - обрабатывает AJAX запросы авторизации

// Проверяем, что это AJAX запрос
if ($_SERVER['HTTP_X_REQUESTED_WITH'] != 'XMLHttpRequest') {
    return '';
}

header('Content-Type: application/json');

if ($_POST['action'] == 'login') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $rememberme = isset($_POST['rememberme']) ? true : false;
    
    $response = $modx->runProcessor('security/login', [
        'username' => $username,
        'password' => $password,
        'rememberme' => $rememberme,
        'login_context' => $modx->context->key
    ]);
    
    if ($response->isError()) {
        echo json_encode(['success' => false, 'message' => 'Неверный логин или пароль']);
    } else {
        echo json_encode(['success' => true]);
    }
    exit;
}

if ($_POST['action'] == 'register') {
    $fullname = trim($_POST['fullname']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];
    $password_confirm = $_POST['password_confirm'];
    
    if ($password !== $password_confirm) {
        echo json_encode(['success' => false, 'message' => 'Пароли не совпадают']);
        exit;
    }
    
    if (strlen($password) < 6) {
        echo json_encode(['success' => false, 'message' => 'Пароль должен быть не менее 6 символов']);
        exit;
    }
    
    $existing = $modx->getObject('modUser', ['username' => $email]);
    if ($existing) {
        echo json_encode(['success' => false, 'message' => 'Пользователь с таким email уже существует']);
        exit;
    }
    
    $user = $modx->newObject('modUser');
    $user->set('username', $email);
    $user->set('password', $password);
    $user->set('active', 1);
    
    $profile = $modx->newObject('modUserProfile');
    $profile->set('fullname', $fullname);
    $profile->set('email', $email);
    $profile->set('phone', $phone);
    $profile->set('blocked', 0);
    
    $user->addOne($profile);
    
    if ($user->save()) {
        $user->joinGroup('Registered');
        echo json_encode(['success' => true, 'message' => 'Регистрация успешна']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Ошибка регистрации']);
    }
    exit;
}

if ($_GET['action'] == 'logout') {
    $modx->user->endSession();
    echo json_encode(['success' => true]);
    exit;
}