<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/includes/auth.php';
try {
    $input = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($input)) { throw new RuntimeException(); }
    foreach (['login', 'email', 'password'] as $key) {
        if (!isset($input[$key]) || !is_string($input[$key])) { throw new RuntimeException(); }
    }
    $login = trim($input['login']);
    $email = strtolower(trim($input['email']));
    $password = $input['password'];
    if (auth_identity_errors($login, $email) !== [] || !auth_password_valid($password)) {
        throw new RuntimeException();
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    printf("INSERT INTO AppUser (login, email, password_hash, role, status) VALUES (0x%s, 0x%s, 0x%s, 'admin', 'approved');\n",
        bin2hex($login), bin2hex($email), bin2hex($hash));
} catch (Throwable $exception) {
    fwrite(STDERR, "Не удалось сформировать SQL. Проверьте логин, email, пароль и наличие PHP 8.1+.\n");
    exit(1);
}
