<?php

declare(strict_types=1);

require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ui.php';
require __DIR__ . '/app/wall.php';
start_session();
require_admin();

$month = month_from($_GET);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_valid(input($_POST, 'csrf'))) {
            throw new DomainException('A página expirou. Tente novamente.');
        }
        $action = input($_POST, 'action');
        if ($action === 'protect') {
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $confirmation = is_string($_POST['confirmation'] ?? null) ? $_POST['confirmation'] : '';
            if ($password !== $confirmation) {
                throw new DomainException('As duas senhas precisam ser iguais.');
            }
            set_wall_password($password);
            flash('Proteção ativada. Compartilhe a nova senha somente com quem pode ver o mural.');
        } elseif ($action === 'public') {
            set_wall_password(null);
            flash('Mural aberto. Qualquer pessoa com o link pode acessá-lo.');
        } else {
            throw new DomainException('Ação inválida.');
        }
        redirect('acesso.php?month=' . $month);
    } catch (DomainException $exception) {
        http_response_code(422);
        $error = ['type' => 'error', 'message' => $exception->getMessage()];
    }
}

$protected = wall_password_hash() !== null;
page_start('Acesso ao mural', 'admin');
admin_header('acesso.php', $month);
?>
<main id="main" class="shell admin-main">
    <div class="admin-heading"><div><p class="eyebrow"><span class="section-index">04</span> VISIBILIDADE</p>
        <h1>Acesso ao mural<span>.</span></h1><p class="muted">Escolha quem pode abrir o mural pelo link do grupo.</p></div></div>
    <?php notice($error ?? take_flash()); ?>
    <div class="editor-grid">
        <section class="panel editor">
            <span class="metric-icon accent"><?= icon('lock', 21) ?></span>
            <h2><?= $protected ? 'Mural protegido' : 'Mural aberto' ?></h2>
            <p class="muted"><?= $protected ? 'Visitantes precisam da senha compartilhada para ver os nomes, fotos e status.' : 'Qualquer pessoa com o link pode ver os nomes, fotos e status.' ?></p>
            <?php if ($protected): ?>
                <form method="post" class="stack-form">
                    <?php csrf_field(); ?>
                    <button class="button danger" name="action" value="public" type="submit" data-confirm="Liberar o mural para qualquer pessoa que tenha o link?">Remover senha do mural</button>
                </form>
            <?php endif; ?>
        </section>
        <section class="panel editor">
            <p class="eyebrow">SENHA COMPARTILHADA</p>
            <h2><?= $protected ? 'Trocar senha do mural' : 'Definir senha do mural' ?></h2>
            <p class="muted">Use uma senha diferente da sua senha administrativa. Ao trocar, os visitantes precisam entrar novamente.</p>
            <form method="post" class="stack-form">
                <?php csrf_field(); ?>
                <label>Senha do mural<input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                <label>Confirmar senha<input name="confirmation" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                <button class="button primary" name="action" value="protect" type="submit"><?= icon('lock', 17) ?> Salvar senha do mural</button>
            </form>
        </section>
    </div>
</main>
<?php page_end(); ?>
