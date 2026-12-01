<?php

declare(strict_types=1);

const REMEMBER_COOKIE = 'bank_remember';
const REMEMBER_LIFETIME = 30 * 24 * 60 * 60;

function remember_cookie(?string $value, int $expires = 0): void
{
    setcookie(REMEMBER_COOKIE, $value ?? '', [
        'expires' => $value === null ? time() - 3600 : $expires,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if ($value === null) { unset($_COOKIE[REMEMBER_COOKIE]); }
}

function remember_parts(): ?array
{
    $value = $_COOKIE[REMEMBER_COOKIE] ?? null;
    if (!is_string($value) || !preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D', $value, $matches)) {
        return null;
    }
    return [$matches[1], $matches[2]];
}

function remember_issue(PDO $pdo, int $userId): array
{
    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_LIFETIME;
    $statement = $pdo->prepare('INSERT INTO AuthToken (selector, id_user, validator_hash, expires_at) VALUES (:selector, :user, :hash, :expires)');
    $statement->execute(['selector' => $selector, 'user' => $userId, 'hash' => hash('sha256', $validator), 'expires' => $expires]);
    return ['selector' => $selector, 'cookie' => $selector . ':' . $validator, 'expires' => $expires];
}

function remember_revoke(PDO $pdo): void
{
    $selector = $_SESSION['remember_selector'] ?? null;
    $userId = positive_id($_SESSION['user_id'] ?? null);
    if (is_string($selector) && $userId !== null) {
        $statement = $pdo->prepare('DELETE FROM AuthToken WHERE selector = :selector AND id_user = :user');
        $statement->execute(['selector' => $selector, 'user' => $userId]);
    }
    $parts = remember_parts();
    if ($parts !== null) {
        $statement = $pdo->prepare('DELETE FROM AuthToken WHERE selector = :selector AND validator_hash = :hash');
        $statement->execute(['selector' => $parts[0], 'hash' => hash('sha256', $parts[1])]);
    }
}

function remember_restore(array $config): ?int
{
    $parts = remember_parts();
    if ($parts === null) {
        if (isset($_COOKIE[REMEMBER_COOKIE])) { remember_cookie(null); }
        return null;
    }
    $pdo = null;
    try {
        $pdo = database($config['db']);
        $find = $pdo->prepare('SELECT id_user FROM AuthToken WHERE selector = :selector');
        $find->execute(['selector' => $parts[0]]);
        $id = $find->fetchColumn();
        if ($id === false) { remember_cookie(null); return null; }
        $pdo->beginTransaction();
        $findUser = $pdo->prepare('SELECT id_user, role, status, login_count, last_login_at FROM AppUser WHERE id_user = :id FOR UPDATE');
        $findUser->execute(['id' => $id]);
        $user = $findUser->fetch();
        $findToken = $pdo->prepare('SELECT validator_hash, expires_at FROM AuthToken WHERE selector = :selector AND id_user = :id FOR UPDATE');
        $findToken->execute(['selector' => $parts[0], 'id' => $id]);
        $token = $findToken->fetch();
        if (!$token || !hash_equals($token['validator_hash'], hash('sha256', $parts[1]))) {
            $pdo->rollBack();
            remember_cookie(null);
            return null;
        }
        if (!$user || $user['status'] !== 'approved' || !in_array($user['role'], ['operator', 'admin'], true) || (int) $token['expires_at'] <= time()) {
            $delete = $pdo->prepare('DELETE FROM AuthToken WHERE selector = :selector');
            $delete->execute(['selector' => $parts[0]]);
            $pdo->commit();
            remember_cookie(null);
            return null;
        }
        if (!session_regenerate_id(true)) { throw new RuntimeException('Session renewal failed'); }
        $validator = bin2hex(random_bytes(32));
        $rotate = $pdo->prepare('UPDATE AuthToken SET validator_hash = :hash WHERE selector = :selector');
        $rotate->execute(['hash' => hash('sha256', $validator), 'selector' => $parts[0]]);
        auth_record_visit($pdo, $user);
        $pdo->commit();
        auth_start_session($user);
        $_SESSION['remember_selector'] = $parts[0];
        remember_cookie($parts[0] . ':' . $validator, (int) $token['expires_at']);
        return (int) $id;
    } catch (Throwable $exception) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('[Bank Auth] Remember restoration failed.');
        return null;
    }
}
