<?php

declare(strict_types=1);

require __DIR__ . '/app/auth.php';
start_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid(input($_POST, 'csrf'))) {
    http_response_code(403);
    exit('Solicitação inválida.');
}
$_SESSION = [];
$cookie = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 3600,
    'path' => $cookie['path'],
    'secure' => $cookie['secure'],
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_destroy();
redirect('login.php');
