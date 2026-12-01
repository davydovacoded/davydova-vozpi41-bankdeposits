<?php

declare(strict_types=1);

$config = require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('admin');

$errors = [];
$pending = [];
$users = [];
$submittedId = null;
$submittedLogin = '';
$submittedEmail = '';
$submittedRole = 'operator';
$pdo = null;
$allowedRoles = ['admin', 'operator'];
$actorUser = current_user();
$actorId = (int) ($actorUser['id_user'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedId = positive_id(auth_input('id_user'));
    $action = auth_input('action');
    $submittedRole = auth_input('role');

    if (!verify_csrf(auth_input('csrf_token'))) {
        http_response_code(403);
        $errors[] = 'Срок действия формы истек. Обновите страницу и повторите попытку.';
    } elseif ($submittedId === null || !in_array($action, ['edit', 'approve', 'change_role'], true)) {
        http_response_code(400);
        $errors[] = 'Некорректный пользователь или действие.';
    } elseif (in_array($action, ['approve', 'change_role'], true) && !in_array($submittedRole, $allowedRoles, true)) {
        http_response_code(400);
        $errors[] = 'Выберите допустимую роль пользователя.';
    } else {
        $submittedLogin = auth_input('login');
        $submittedEmail = strtolower(auth_input('email'));
        if ($action === 'edit') {
            $errors = auth_identity_errors($submittedLogin, $submittedEmail);
        }

        if ($errors === []) {
            try {
                $pdo = database($config['db']);
                $pdo->beginTransaction();

                $actorStatement = $pdo->prepare('SELECT id_user, role, status FROM AppUser WHERE id_user = :id FOR UPDATE');
                $actorStatement->execute(['id' => $actorId]);
                $actor = $actorStatement->fetch();

                if (!$actor || $actor['role'] !== 'admin' || $actor['status'] !== 'approved') {
                    $pdo->rollBack();
                    http_response_code(403);
                    $errors[] = 'Недостаточно прав для доступа к данному разделу';
                } else {
                    $targetStatement = $pdo->prepare('SELECT id_user, login, role, status FROM AppUser WHERE id_user = :id FOR UPDATE');
                    $targetStatement->execute(['id' => $submittedId]);
                    $target = $targetStatement->fetch();

                    if (!$target) {
                        $pdo->rollBack();
                        $errors[] = 'Пользователь не найден. Обновите страницу.';
                    } elseif ($action === 'edit' || $action === 'approve') {
                        if ($target['status'] !== 'pending') {
                            $pdo->rollBack();
                            $errors[] = 'Заявка уже рассмотрена. Обновите список.';
                        } elseif ($action === 'edit') {
                            $update = $pdo->prepare("UPDATE AppUser SET login = :login, email = :email WHERE id_user = :id AND status = 'pending'");
                            $update->execute(['login' => $submittedLogin, 'email' => $submittedEmail, 'id' => $submittedId]);
                            $pdo->commit();
                            flash('success', 'Данные заявки сохранены.');
                            redirect('/admin/users.php');
                        } else {
                            $update = $pdo->prepare("UPDATE AppUser SET role = :role, status = 'approved' WHERE id_user = :id AND status = 'pending'");
                            $update->execute(['role' => $submittedRole, 'id' => $submittedId]);
                            $pdo->commit();
                            flash('success', 'Заявка одобрена. Назначенная роль: ' . ($submittedRole === 'admin' ? 'администратор.' : 'оператор.'));
                            redirect('/admin/users.php');
                        }
                    } elseif ($target['status'] !== 'approved') {
                        $pdo->rollBack();
                        $errors[] = 'Роль можно изменить только у одобренного пользователя.';
                    } elseif ($submittedId === $actorId && $submittedRole !== 'admin') {
                        $pdo->rollBack();
                        $errors[] = 'Нельзя понизить собственную роль администратора.';
                    } else {
                        if ($target['role'] === 'admin' && $submittedRole === 'operator') {
                            $adminLocks = $pdo->query("SELECT id_user FROM AppUser WHERE role = 'admin' AND status = 'approved' FOR UPDATE")->fetchAll();
                            if (count($adminLocks) <= 1) {
                                $pdo->rollBack();
                                $errors[] = 'Нельзя понизить роль последнего действующего администратора.';
                            }
                        }

                        if ($errors === []) {
                            $update = $pdo->prepare("UPDATE AppUser SET role = :role WHERE id_user = :id AND status = 'approved'");
                            $update->execute(['role' => $submittedRole, 'id' => $submittedId]);
                            $pdo->commit();
                            flash('success', 'Роль пользователя ' . $target['login'] . ' изменена на «' . ($submittedRole === 'admin' ? 'Администратор' : 'Оператор') . '».');
                            redirect('/admin/users.php');
                        }
                    }
                }
            } catch (Throwable $exception) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $duplicate = $exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062;
                $errors[] = $duplicate ? 'Этот логин или email уже используется.' : 'Не удалось сохранить изменения. Повторите попытку позже.';
                error_log('[Bank Auth] Administration action failed.');
            }
        }
    }
}

try {
    $pdo = database($config['db']);
    $pending = $pdo->query("SELECT id_user, login, email, created_at FROM AppUser WHERE status = 'pending' ORDER BY created_at, id_user")->fetchAll();
    $users = $pdo->query('SELECT id_user, login, email, role, status, created_at FROM AppUser ORDER BY id_user')->fetchAll();
} catch (Throwable $exception) {
    $errors[] = 'Не удалось загрузить список пользователей. Повторите попытку позже.';
    error_log('[Bank Auth] Administration lists failed.');
}

$pageTitle = 'Администрирование';
$currentSection = 'users';
$message = consume_flash();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="administration-page">
<section class="page-heading records-heading">
    <div>
        <h1>Администрирование</h1>
        <p>Одобрение заявок и управление ролями пользователей.</p>
    </div>
</section>

<?php if ($message): ?><div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>" role="status"><?= e($message['message']) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endforeach; ?>

<section class="administration-section" aria-labelledby="requests-title">
    <div class="section-heading administration-heading">
        <div><h2 id="requests-title">Заявки пользователей</h2><p>Проверьте данные и выберите роль перед одобрением.</p></div>
    </div>
    <?php if ($pending === []): ?>
        <div class="empty-state administration-empty">Ожидающих заявок нет.</div>
    <?php else: ?>
        <div class="requests-list">
        <?php foreach ($pending as $applicant): ?>
        <?php
        $id = (int) $applicant['id_user'];
        $retry = $errors !== [] && $submittedId === $id && ($_POST['action'] ?? null) === 'edit';
        ?>
        <article class="form-card request-card" aria-labelledby="request-<?= e($id) ?>">
            <h3 id="request-<?= e($id) ?>"><?= e($applicant['login']) ?></h3>
            <p>Email: <?= e($applicant['email']) ?></p>
            <p>Дата регистрации: <time datetime="<?= e($applicant['created_at']) ?>"><?= e($applicant['created_at']) ?></time></p>
            <form method="post" action="/admin/users.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id_user" value="<?= e($id) ?>">
                <input type="hidden" name="action" value="edit">
                <div class="form-grid">
                    <div class="form-field"><label for="login-<?= e($id) ?>">Логин</label><input id="login-<?= e($id) ?>" name="login" value="<?= e($retry ? $submittedLogin : $applicant['login']) ?>" maxlength="50" required></div>
                    <div class="form-field"><label for="email-<?= e($id) ?>">Email</label><input id="email-<?= e($id) ?>" name="email" type="email" value="<?= e($retry ? $submittedEmail : $applicant['email']) ?>" maxlength="190" required></div>
                </div>
                <div class="form-actions"><button class="button button-secondary" type="submit">Сохранить изменения</button></div>
            </form>
            <form method="post" action="/admin/users.php" class="approval-form" onsubmit="return confirm('Одобрить заявку и назначить выбранную роль?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id_user" value="<?= e($id) ?>">
                <input type="hidden" name="action" value="approve">
                <div class="approval-controls">
                    <div class="form-field"><label for="approval-role-<?= e($id) ?>">Роль пользователя</label><select id="approval-role-<?= e($id) ?>" name="role"><option value="operator" selected>Оператор</option><option value="admin">Администратор</option></select></div>
                    <button class="button button-primary" type="submit">Одобрить заявку</button>
                </div>
            </form>
        </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="administration-section records-section" aria-labelledby="users-title" data-enhanced-table>
    <div class="records-toolbar">
        <div><h2 id="users-title">Пользователи</h2><p class="muted">Все зарегистрированные учетные записи.</p></div>
        <label class="table-search"><span class="visually-hidden">Поиск по логину и email</span><input type="search" placeholder="Поиск по логину или email" data-table-search autocomplete="off"></label>
    </div>
    <?php if ($users === []): ?>
        <div class="empty-state administration-empty">Пользователи не найдены.</div>
    <?php else: ?>
        <div class="table-wrap records-table-wrap users-table-wrap">
        <table class="data-table users-table">
            <thead><tr>
                <th><button class="sort-button" type="button" data-sort-key="id" data-sort-type="number">ID <span class="sort-indicator" aria-hidden="true">↕</span></button></th>
                <th><button class="sort-button" type="button" data-sort-key="login">Логин <span class="sort-indicator" aria-hidden="true">↕</span></button></th>
                <th><button class="sort-button" type="button" data-sort-key="email">Email <span class="sort-indicator" aria-hidden="true">↕</span></button></th>
                <th><button class="sort-button" type="button" data-sort-key="role">Роль <span class="sort-indicator" aria-hidden="true">↕</span></button></th>
                <th><button class="sort-button" type="button" data-sort-key="status">Статус <span class="sort-indicator" aria-hidden="true">↕</span></button></th>
                <th><button class="sort-button" type="button" data-sort-key="created">Дата регистрации <span class="sort-indicator" aria-hidden="true">↕</span></button></th>
                <th class="users-actions-heading">Действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($users as $listedUser): ?>
            <?php
            $userId = (int) $listedUser['id_user'];
            $isApproved = $listedUser['status'] === 'approved';
            $roleLabel = $listedUser['role'] === 'admin' ? 'Администратор' : 'Оператор';
            $statusLabel = $isApproved ? 'Одобрен' : 'Ожидает';
            ?>
            <tr data-table-row data-search-value="<?= e($listedUser['login'] . ' ' . $listedUser['email']) ?>">
                <td data-column="id" data-sort-value="<?= e($userId) ?>"><?= e($userId) ?></td>
                <td data-column="login"><strong><?= e($listedUser['login']) ?></strong></td>
                <td data-column="email"><?= e($listedUser['email']) ?></td>
                <td data-column="role" data-sort-value="<?= e($roleLabel) ?>"><span class="user-role user-role-<?= e($listedUser['role']) ?>"><?= e($roleLabel) ?></span></td>
                <td data-column="status" data-sort-value="<?= e($statusLabel) ?>"><span class="user-status user-status-<?= e($listedUser['status']) ?>"><?= e($statusLabel) ?></span></td>
                <td data-column="created" data-sort-value="<?= e($listedUser['created_at']) ?>"><time datetime="<?= e($listedUser['created_at']) ?>"><?= e($listedUser['created_at']) ?></time></td>
                <td class="users-actions-cell">
                    <?php if ($isApproved): ?>
                        <button class="button button-secondary button-small" type="button" data-role-editor-toggle="role-editor-<?= e($userId) ?>" aria-expanded="false">Изменить роль</button>
                        <div class="role-editor" id="role-editor-<?= e($userId) ?>" hidden>
                            <form method="post" action="/admin/users.php" onsubmit="return confirm('Сохранить новую роль пользователя <?= e($listedUser['login']) ?>?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="id_user" value="<?= e($userId) ?>">
                                <input type="hidden" name="action" value="change_role">
                                <label for="user-role-<?= e($userId) ?>">Новая роль</label>
                                <select id="user-role-<?= e($userId) ?>" name="role">
                                    <option value="operator"<?= $listedUser['role'] === 'operator' ? ' selected' : '' ?>>Оператор</option>
                                    <option value="admin"<?= $listedUser['role'] === 'admin' ? ' selected' : '' ?>>Администратор</option>
                                </select>
                                <button class="button button-primary button-small" type="submit">Сохранить</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <span class="muted">Через заявку</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="table-no-results" data-table-empty hidden>По вашему запросу ничего не найдено.</p>
        </div>
    <?php endif; ?>
</section>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
