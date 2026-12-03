<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';

function loadUser(): ?array
{
    $token = (string)($_COOKIE['dni_sid'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $row = one(
        'SELECT u.*, s.token_hash FROM sessions s JOIN users u ON u.id = s.user_id
         WHERE s.token_hash = :hash AND s.expires_at > :now',
        ['hash' => hash('sha256', $token), 'now' => (int)floor(microtime(true) * 1000)]
    );
    if (!$row || !dbBool($row['active'])) {
        return null;
    }
    unset($row['password_hash']);
    if (empty($row['last_seen']) || strtotime((string)$row['last_seen']) < time() - 300) {
        query('UPDATE users SET last_seen = CURRENT_TIMESTAMP WHERE id = :id', ['id' => $row['id']]);
    }
    return $row;
}

function startUserSession(int $userId): void
{
    $token = bin2hex(random_bytes(32));
    query('INSERT INTO sessions(token_hash, user_id, expires_at) VALUES(:hash, :user, :expires)', [
        'hash' => hash('sha256', $token),
        'user' => $userId,
        'expires' => (int)floor(microtime(true) * 1000) + 14 * 86400000,
    ]);
    setcookie('dni_sid', $token, [
        'expires' => time() + 14 * 86400,
        'path' => '/',
        'secure' => config('COOKIE_SECURE') === 'true',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function endUserSession(?array $user): void
{
    $hash = (string)($user['token_hash'] ?? '');
    if ($hash !== '') {
        query('DELETE FROM sessions WHERE token_hash = :hash', ['hash' => $hash]);
    } elseif (!empty($_COOKIE['dni_sid'])) {
        query('DELETE FROM sessions WHERE token_hash = :hash', ['hash' => hash('sha256', (string)$_COOKIE['dni_sid'])]);
    }
    setcookie('dni_sid', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => config('COOKIE_SECURE') === 'true',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

