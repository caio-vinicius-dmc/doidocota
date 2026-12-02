<?php

declare(strict_types=1);

function wall_password_hash(): ?string
{
    return query('SELECT password_hash FROM wall_settings WHERE id = 1')->fetchColumn() ?: null;
}

function wall_access_allowed(string $hash): bool
{
    global $config;
    $access = $_SESSION['wall_access'] ?? [];
    return ($access['db_name'] ?? '') === $config['db_name']
        && ($access['expires'] ?? 0) > time()
        && hash_equals(hash('sha256', $hash), $access['version'] ?? '');
}

function unlock_wall(string $hash, string $password): void
{
    global $config;
    $client = reserve_login_attempt('wall');
    if (strlen($password) > 72 || str_contains($password, "\0") || !password_verify($password, $hash)) {
        throw new DomainException('Senha do mural incorreta.');
    }
    query('DELETE FROM login_limits WHERE client_key = ?', [$client]);
    session_regenerate_id(true);
    $_SESSION['wall_access'] = [
        'db_name' => $config['db_name'],
        'expires' => time() + 43200,
        'version' => hash('sha256', $hash),
    ];
}

function set_wall_password(?string $password): void
{
    $hash = null;
    if ($password !== null) {
        if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password) < 8 || strlen($password) > 72
            || trim($password) === '' || str_contains($password, "\0")) {
            throw new DomainException('Use uma senha de pelo menos 8 caracteres e até 72 bytes.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
    }
    query(
        'INSERT INTO wall_settings (id, password_hash) VALUES (1, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)',
        [$hash]
    );
}
