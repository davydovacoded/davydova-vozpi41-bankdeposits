<?php

declare(strict_types=1);

function current_user(): ?array
{
    global $config;
    static $resolved = false;
    static $user = null;
    if ($resolved) {
        return $user;
    }
    $resolved = true;
    $id = positive_id($_SESSION['user_id'] ?? null);
    if ($id === null) {
        $id = remember_restore($config);
    }
    if ($id === null) {
        unset($_SESSION['user_id'], $_SESSION['role']);
        return null;
    }
    try {
        $statement = database($config['db'])->prepare(
            "SELECT id_user, login, email, role, status, login_count, previous_login_at FROM AppUser WHERE id_user = :id"
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        if ($row && $row['status'] === 'approved' && in_array($row['role'], ['admin', 'operator'], true)) {
            $_SESSION['role'] = $row['role'];
            $user = $row;
            return $user;
        }
    } catch (Throwable $exception) {
        error_log('[Bank Auth] User lookup failed.');
    }
    unset($_SESSION['user_id'], $_SESSION['role']);
    return null;
}

function auth_input(string $name, bool $trim = true): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? ($trim ? trim($value) : $value) : '';
}

function auth_identity_errors(string $login, string $email): array
{
    $errors = [];
    if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/D', $login)) {
        $errors[] = 'Логин: от 3 до 50 латинских букв, цифр или символов подчеркивания.';
    }
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Укажите корректный email длиной до 190 символов.';
    }
    return $errors;
}

function auth_password_valid(string $password): bool
{
    return strlen($password) >= 8 && strlen($password) <= 72 && !str_contains($password, "\0");
}

function current_role(): string
{
    $user = current_user();
    return $user === null ? 'guest' : (string) $user['role'];
}

function require_role(string ...$roles): void
{
    if (in_array(current_role(), $roles, true)) {
        return;
    }

    http_response_code(403);
    header('Cache-Control: no-store');
    $pageTitle = 'Доступ ограничен';
    $currentSection = 'access';
    require __DIR__ . '/header.php';
    require __DIR__ . '/access-denied.php';
    require __DIR__ . '/footer.php';
    exit;
}

function auth_record_visit(PDO $pdo, array $user): void
{
    $update = $pdo->prepare('UPDATE AppUser SET previous_login_at = :previous, last_login_at = :now, login_count = login_count + 1 WHERE id_user = :id');
    $update->execute(['previous' => $user['last_login_at'], 'now' => date('Y-m-d H:i:s'), 'id' => $user['id_user']]);
}

function auth_start_session(array $user): void
{
    $_SESSION = [
        'user_id' => (int) $user['id_user'],
        'role' => $user['role'],
        'visit_count' => (int) $user['login_count'] + 1,
        'previous_visit' => $user['last_login_at'],
    ];
}
