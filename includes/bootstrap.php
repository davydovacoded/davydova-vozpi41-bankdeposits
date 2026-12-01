<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(static function (Throwable $exception): void {
    error_log('[Bank Deposits] Unhandled application error: ' . get_class($exception));
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Сервис временно недоступен</title><link rel="stylesheet" href="/assets/css/app.css"><main class="access-card"><h1>Сервис временно недоступен</h1><p>Повторите попытку позже.</p><a class="button button-primary" href="/">На главную</a></main></html>';
});

$projectRoot = dirname(__DIR__);
if (is_file($projectRoot . '/config/maintenance.flag')) {
    http_response_code(503);
    header('Retry-After: 600');
    header('Cache-Control: no-store');
    exit('Сайт временно закрыт на обновление. Пожалуйста, зайдите позже.');
}
$configPath = $projectRoot . '/config/config.php';

if (!is_file($configPath)) {
    throw new RuntimeException('Рабочий файл конфигурации не найден.');
}

$config = require $configPath;

if (!is_array($config) || !isset($config['app'], $config['db'])) {
    throw new RuntimeException('Рабочий файл конфигурации имеет неверную структуру.');
}

$debug = (bool) ($config['app']['debug'] ?? false);

error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' && $debug ? '1' : '0');
$timezone = (string) ($config['app']['timezone'] ?? 'Europe/Moscow');
date_default_timezone_set($timezone);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('bank_deposits_session');
    session_start([
        'cookie_httponly' => true,
        'cookie_path' => '/',
        'use_only_cookies' => true,
        'cookie_secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

require_once $projectRoot . '/includes/helpers.php';
require_once $projectRoot . '/includes/database.php';
require_once $projectRoot . '/includes/auth.php';
require_once $projectRoot . '/includes/remember.php';

header('Cache-Control: no-store');

return $config;
