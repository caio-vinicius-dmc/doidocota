<?php

declare(strict_types=1);

require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ui.php';
start_session();

if (isset($_SESSION['admin_id'])) {
    redirect('controle.php');
}

$setup = $local && !(bool) query('SELECT EXISTS(SELECT 1 FROM admins)')->fetchColumn();
$username = '';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = input($_POST, 'username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    try {
        if (!csrf_valid(input($_POST, 'csrf'))) {
            throw new DomainException('A página expirou. Tente novamente.');
        }
        if ($setup) {
            $hash = admin_hash($username, $password);
            try {
                query('INSERT INTO admins (id, username, password_hash) VALUES (1, ?, ?)', [$username, $hash]);
            } catch (PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                    throw $exception;
                }
                redirect('login.php');
            }
            sign_in(['id' => 1]);
            redirect('controle.php');
        }
        $admin = strlen($username) <= 48 && strlen($password) <= 72 && !str_contains($password, "\0")
            ? authenticate($username, $password)
            : null;
        if (!$admin) {
            throw new DomainException('Usuário ou senha inválidos.');
        }
        sign_in($admin);
        redirect('controle.php');
    } catch (DomainException $exception) {
        http_response_code(422);
        $error = ['type' => 'error', 'message' => $exception->getMessage()];
    }
}

page_start($setup ? 'Configuração inicial' : 'Entrar', 'admin login');
?>
<header class="topbar"><div class="shell topbar-inner">
    <?php brand('ÁREA ADMINISTRATIVA'); ?>
    <a class="button quiet" href="index.php"><?= icon('left', 16) ?> Voltar ao mural</a>
</div></header>
<main id="main" class="shell login-main">
    <section class="panel login-card" aria-labelledby="login-title">
        <span class="metric-icon accent"><?= icon('lock', 23) ?></span>
        <p class="eyebrow">ÁREA ADMINISTRATIVA</p>
        <h1 id="login-title"><?= $setup ? 'Primeiro acesso' : 'Bem-vindo de volta.' ?></h1>
        <p class="muted"><?= $setup ? 'Crie sua conta para administrar as cotas neste XAMPP.' : 'Entre para acompanhar as cotas e organizar as despesas do grupo.' ?></p>
        <?php notice($error); ?>
        <form method="post" class="stack-form">
            <?php csrf_field(); ?>
            <label>Usuário
                <input name="username" value="<?= h($username) ?>" autocomplete="username" maxlength="48" required <?= $setup ? 'minlength="3" pattern="[a-zA-Z0-9_.\-]{3,48}"' : '' ?>>
            </label>
            <label>Senha
                <input name="password" type="password" autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>" maxlength="72" required <?= $setup ? 'minlength="12" aria-describedby="password-hint"' : '' ?>>
            </label>
            <?php if ($setup): ?><small class="muted" id="password-hint">Use pelo menos 12 caracteres.</small><?php endif; ?>
            <button class="button primary" type="submit"><?= $setup ? 'Criar conta e entrar' : 'Entrar no painel' ?><?= icon('arrow', 18) ?></button>
        </form>
    </section>
</main>
<?php page_end(); ?>
