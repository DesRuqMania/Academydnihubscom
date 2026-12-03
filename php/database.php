<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = config('DB_HOST', 'localhost');
    $port = config('DB_PORT', '3306');
    $name = config('DB_NAME', 'dni_hub_academy');
    $user = config('DB_USER', 'root');
    $password = config('DB_PASSWORD', '');
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
        ]
    );
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function insertAndGetId(string $sql, array $params = []): int
{
    query($sql, $params);
    return (int)db()->lastInsertId();
}

function one(string $sql, array $params = []): ?array
{
    $row = query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function all(string $sql, array $params = []): array
{
    return query($sql, $params)->fetchAll();
}

function setting(string $key, ?string $default = null): ?string
{
    $row = one('SELECT value FROM settings WHERE `key` = :key', ['key' => $key]);
    return $row['value'] ?? $default;
}

function setSetting(string $key, string $value): void
{
    query(
        'INSERT INTO settings (`key`, value) VALUES(:key, :value)
         ON DUPLICATE KEY UPDATE value = VALUES(value)',
        ['key' => $key, 'value' => $value]
    );
}

