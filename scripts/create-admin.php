<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/auth.php';

$username = $argv[1] ?? '';
$sqlOnly = ($argv[2] ?? '') === '--sql';
if ($username === '' || (isset($argv[2]) && !$sqlOnly) || isset($argv[3])) {
    fwrite(STDERR, "Uso: php scripts/create-admin.php usuario [--sql]\n");
    exit(1);
}

// Generate a strong password without putting secrets in shell arguments or history.
$password = bin2hex(random_bytes(18));
try {
    $hash = admin_hash($username, $password);
    if ($sqlOnly) {
        // admin_hash validates the username alphabet. Both values are safe in SQL string literals.
        printf("INSERT INTO admins (username, password_hash) VALUES ('%s', '%s');\n", $username, $hash);
        fwrite(STDERR, "Senha gerada para {$username}: {$password}\n");
        exit;
    }
    query('INSERT INTO admins (username, password_hash) VALUES (?, ?)', [$username, $hash]);
} catch (DomainException | PDOException $error) {
    fwrite(STDERR, ($error instanceof DomainException ? $error->getMessage() : 'Verifique o banco e se o usuário já existe.') . PHP_EOL);
    exit(1);
}
echo "Usuário criado: {$username}\nSenha gerada: {$password}\n";
