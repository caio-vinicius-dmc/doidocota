<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function start_session(): void
{
    global $config, $secure;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('DOIDOCOTASESSID');
    $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    session_set_cookie_params([
        'path' => rtrim($path, '/') . '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    if (isset($_SESSION['admin_id']) && (($_SESSION['db_name'] ?? '') !== $config['db_name'] || time() - $_SESSION['last_seen'] > 1800)) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_valid(string $token): bool
{
    return $token !== '' && hash_equals(csrf_token(), $token);
}

function require_admin(bool $json = false): void
{
    if (!isset($_SESSION['admin_id'])) {
        if ($json) {
            json_response(401, ['message' => 'A sessão expirou. Entre novamente para continuar.']);
        }
        redirect('login.php');
    }
    $_SESSION['last_seen'] = time();
}

function json_response(int $code, array $payload): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

function sign_in(array $admin): void
{
    global $config;
    session_regenerate_id(true);
    $_SESSION = ['admin_id' => (int) $admin['id'], 'last_seen' => time(), 'db_name' => $config['db_name']];
}

function reserve_login_attempt(string $scope): string
{
    $client = hash('sha256', $scope . ':' . $_SERVER['REMOTE_ADDR']);
    query(
        'INSERT INTO login_limits (client_key, attempts, expires_at)
         VALUES (?, 1, CURRENT_TIMESTAMP + INTERVAL 10 MINUTE)
         ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= CURRENT_TIMESTAMP, 1, LEAST(attempts + 1, 9)),
         expires_at = IF(expires_at <= CURRENT_TIMESTAMP, VALUES(expires_at), expires_at)',
        [$client]
    );
    if (random_int(1, 100) === 1) {
        query('DELETE FROM login_limits WHERE expires_at <= CURRENT_TIMESTAMP');
    }
    if ((int) query('SELECT attempts FROM login_limits WHERE client_key = ?', [$client])->fetchColumn() > 8) {
        throw new DomainException('Muitas tentativas. Aguarde até 10 minutos e tente novamente.');
    }
    return $client;
}

function authenticate(string $username, string $password): ?array
{
    $client = reserve_login_attempt('admin');
    $admin = query('SELECT id, password_hash FROM admins WHERE username = ?', [$username])->fetch(PDO::FETCH_ASSOC);
    $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    if (!password_verify($password, $admin['password_hash'] ?? $dummyHash) || !$admin) {
        return null;
    }
    query('DELETE FROM login_limits WHERE client_key = ?', [$client]);
    if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
        query('UPDATE admins SET password_hash = ? WHERE id = ? AND password_hash = ?', [
            password_hash($password, PASSWORD_DEFAULT), $admin['id'], $admin['password_hash'],
        ]);
    }
    return $admin;
}

function admin_hash(string $username, string $password): string
{
    if (!preg_match('/\A[a-zA-Z0-9_.-]{3,48}\z/', $username)) {
        throw new DomainException('Use de 3 a 48 letras sem acento, números, pontos, hífens ou sublinhados no usuário.');
    }
    if (mb_strlen($password, 'UTF-8') < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Use uma senha de pelo menos 12 caracteres e até 72 bytes.');
    }
    return password_hash($password, PASSWORD_DEFAULT);
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $message;
}
