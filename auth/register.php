<?php

declare(strict_types=1);
$config = require dirname(__DIR__) . '/includes/bootstrap.php';
if (current_user() !== null) { redirect('/'); }
$errors = [];
$login = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = auth_input('login');
    $email = strtolower(auth_input('email'));
    $password = auth_input('password', false);
    $confirmation = auth_input('confirmation', false);
    $errors = auth_identity_errors($login, $email);
    if (!verify_csrf(auth_input('csrf_token'))) { $errors[] = 'Срок действия формы истек. Повторите попытку.'; }
    if (!auth_password_valid($password)) { $errors[] = 'Пароль должен занимать от 8 до 72 байт и не содержать нулевой символ. Для латиницы один символ — один байт.'; }
    if ($password !== $confirmation) { $errors[] = 'Пароли не совпадают.'; }
    if ($errors === []) {
        try {
            $pdo = database($config['db']);
            $check = $pdo->prepare('SELECT login, email FROM AppUser WHERE login = :login OR email = :email');
            $check->execute(['login' => $login, 'email' => $email]);
            if ($check->fetch()) {
                $errors[] = 'Пользователь с таким логином или email уже существует.';
            } else {
                $statement = $pdo->prepare("INSERT INTO AppUser (login, email, password_hash, role, status) VALUES (:login, :email, :hash, 'operator', 'pending')");
                $statement->execute(['login' => $login, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
                flash('success', 'Заявка успешно отправлена на рассмотрение. Вход станет доступен после одобрения администратором.');
                redirect('/auth/login.php');
            }
        } catch (PDOException $exception) {
            $errors[] = ($exception->errorInfo[1] ?? null) === 1062
                ? 'Пользователь с таким логином или email уже существует.'
                : 'Не удалось отправить заявку. Повторите попытку позже.';
            error_log('[Bank Auth] Registration failed.');
        } catch (Throwable $exception) {
            $errors[] = 'Не удалось отправить заявку. Повторите попытку позже.';
            error_log('[Bank Auth] Registration failed.');
        }
    }
}
$pageTitle = 'Регистрация';
$currentSection = 'auth';
require dirname(__DIR__) . '/includes/header.php';
?>
<section class="auth-panel">
<h1>Регистрация</h1>
<p>Создайте заявку. Доступ оператора предоставляется после одобрения.</p>
<?php foreach ($errors as $error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endforeach; ?>
<form class="form-card" method="post">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<div class="form-grid">
<?php foreach ([['login', 'Логин', 'text', $login, 'username'], ['email', 'Email', 'email', $email, 'email'], ['password', 'Пароль', 'password', '', 'new-password'], ['confirmation', 'Подтверждение пароля', 'password', '', 'new-password']] as [$name, $label, $type, $value, $autocomplete]): ?>
<div class="form-field form-field-full"><label for="<?= e($name) ?>"><?= e($label) ?></label>
<input id="<?= e($name) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" autocomplete="<?= e($autocomplete) ?>" required></div>
<?php endforeach; ?>
</div>
<p>Логин: 3–50 латинских букв, цифр или _. Пароль: 8–72 байта.</p>
<div class="form-actions"><button class="button button-primary" type="submit">Отправить заявку</button><a class="button button-secondary" href="/auth/login.php">Авторизоваться</a></div>
</form></section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
