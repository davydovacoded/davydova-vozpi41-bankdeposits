<?php

declare(strict_types=1);
$config = require dirname(__DIR__) . '/includes/bootstrap.php';
if (current_user() !== null) { redirect('/'); }
$error = '';
$identity = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identity = auth_input('identity');
    $password = auth_input('password', false);
    if (!verify_csrf(auth_input('csrf_token'))) {
        $error = 'Срок действия формы истек. Повторите попытку.';
    } elseif ($identity === '' || strlen($identity) > 190 || !auth_password_valid($password)) {
        $error = 'Неверный логин или пароль.';
    } else {
        $pdo = null;
        try {
            $pdo = database($config['db']);
            $pdo->beginTransaction();
            $statement = $pdo->prepare('SELECT id_user, password_hash, role, status, login_count, last_login_at FROM AppUser WHERE login = :login OR email = :email LIMIT 1 FOR UPDATE');
            $statement->execute(['login' => $identity, 'email' => $identity]);
            $user = $statement->fetch();
            $hash = $user ? $user['password_hash'] : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            $valid = password_verify($password, $hash);
            if (!$user || !$valid) {
                $error = 'Неверный логин или пароль.';
            } elseif ($user['status'] !== 'approved') {
                $error = 'Заявка ожидает одобрения администратором.';
            } elseif (!in_array($user['role'], ['admin', 'operator'], true)) {
                $error = 'Доступ к учетной записи закрыт.';
            } else {
                if (!session_regenerate_id(true)) { throw new RuntimeException('Session renewal failed'); }
                remember_revoke($pdo);
                $cleanup = $pdo->prepare('DELETE FROM AuthToken WHERE id_user = :id AND expires_at <= :now');
                $cleanup->execute(['id' => $user['id_user'], 'now' => time()]);
                $remember = auth_input('remember') === '1'
                    ? remember_issue($pdo, (int) $user['id_user']) : null;
                auth_record_visit($pdo, $user);
                $pdo->commit();
                auth_start_session($user);
                if ($remember !== null) {
                    $_SESSION['remember_selector'] = $remember['selector'];
                    remember_cookie($remember['cookie'], $remember['expires']);
                } else {
                    remember_cookie(null);
                }
                redirect('/');
            }
            $pdo->rollBack();
        } catch (Throwable $exception) {
            if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
            $error = 'Не удалось выполнить вход. Повторите попытку позже.';
            error_log('[Bank Auth] Login failed.');
        }
    }
}
$pageTitle = 'Авторизация';
$currentSection = 'auth';
$message = consume_flash();
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="auth-panel"><h1>Авторизация</h1>
<?php if ($message): ?><div class="alert alert-success" role="status"><?= e($message['message']) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<form class="form-card" method="post">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<div class="form-grid">
<div class="form-field form-field-full"><label for="identity">Логин или email</label><input id="identity" name="identity" value="<?= e($identity) ?>" autocomplete="username" maxlength="190" required></div>
<div class="form-field form-field-full"><label for="password">Пароль</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
</div>
<label class="remember-option"><input type="checkbox" name="remember" value="1" <?= auth_input('remember') === '1' ? 'checked' : '' ?>> Запомнить меня на 30 дней</label>
<div class="form-actions"><button class="button button-primary" type="submit">Войти</button><a class="button button-secondary" href="/auth/register.php">Регистрация</a></div>
</form></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
