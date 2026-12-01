<?php

declare(strict_types=1);
$config = require dirname(__DIR__) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf(auth_input('csrf_token'))) {
    http_response_code($_SERVER['REQUEST_METHOD'] !== 'POST' ? 405 : 403);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); }
    $pageTitle = 'Выход из системы';
    $currentSection = 'auth';
    require dirname(__DIR__) . '/includes/header.php';
    echo '<section class="access-card"><h1>Не удалось выполнить выход</h1><p>Вернитесь на главную и воспользуйтесь кнопкой «Выйти».</p><a class="button button-primary" href="/">На главную</a></section>';
    require dirname(__DIR__) . '/includes/footer.php';
    exit;
}
try {
    remember_revoke(database($config['db']));
} catch (Throwable $exception) {
    http_response_code(503);
    error_log('[Bank Auth] Token revocation failed.');
    $pageTitle = 'Выход из системы';
    $currentSection = 'auth';
    require dirname(__DIR__) . '/includes/header.php';
    echo '<section class="access-card"><h1>Не удалось завершить выход</h1><p>Не удалось отозвать токен устройства. Повторите выход, когда подключение к базе восстановится.</p><a class="button button-primary" href="/">На главную</a></section>';
    require dirname(__DIR__) . '/includes/footer.php';
    exit;
}
remember_cookie(null);
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => $params['secure'],
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_destroy();
redirect('/');
