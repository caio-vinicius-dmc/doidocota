<?php

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

$config = [
    'environment' => 'local',
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'doidocota',
    'db_user' => 'root',
    'db_password' => '',
];
if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_replace($config, require __DIR__ . '/config.local.php');
}

$secure = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
$local = $config['environment'] === 'local';

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: fullscreen=(self)');
    header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    header('Cache-Control: no-store');
    if (!defined('PUBLIC_PAGE')) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    $localHost = preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/i', $_SERVER['HTTP_HOST'] ?? '') === 1;
    $localClient = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    if (($local && !defined('PUBLIC_PAGE') && !($localHost && $localClient)) || (!$local && !$secure)) {
        http_response_code(403);
        exit($local ? 'A instalação local aceita somente acesso pelo próprio computador.' : 'Acesse a aplicação por HTTPS.');
    }
    set_exception_handler(static function (Throwable $error): void {
        error_log((string) $error);
        http_response_code(500);
        $message = 'Não foi possível carregar o DoidoCota. Verifique a configuração do servidor.';
        $code = 'DC-500';
        if ($error instanceof PDOException) {
            $driverCode = (int) ($error->errorInfo[1] ?? 0);
            [$code, $message] = match ($driverCode) {
                1045, 1698 => ['DC-DB-ACESSO', 'O acesso ao banco foi recusado. Confira o usuário e a senha do banco na configuração do site.'],
                1049 => ['DC-DB-NOME', 'O banco configurado não foi encontrado. Confira o nome do banco na configuração do site.'],
                2002, 2003, 2006, 2013 => ['DC-DB-CONEXAO', 'Não foi possível conectar ao banco. Confira o servidor do banco na configuração do site.'],
                1146, 1054 => ['DC-DB-ESTRUTURA', 'A estrutura do banco precisa ser atualizada. Importe o schema.sql da versão atual no banco do site.'],
                default => [$code, $message],
            };
        }
        if (defined('JSON_RESPONSE')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['message' => $message . ' (' . $code . ')']);
            return;
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo $message . ' (' . $code . ')';
    });
}

function db(): PDO
{
    global $config;
    static $connection;
    return $connection ??= new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_port'], $config['db_name']),
        $config['db_user'],
        $config['db_password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function h(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(array $source, string $name): string
{
    $value = $source[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

require_once __DIR__ . '/ledger.php';
require_once __DIR__ . '/finance.php';
