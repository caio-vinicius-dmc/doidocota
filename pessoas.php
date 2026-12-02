<?php

declare(strict_types=1);

require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/photos.php';
require __DIR__ . '/app/ui.php';
start_session();
require_admin();

$month = month_from($_GET);
$viewInactive = input($_GET, 'view') === 'inactive';
$url = 'pessoas.php?month=' . $month . ($viewInactive ? '&view=inactive' : '');
$formError = null;
$activeAction = input($_POST, 'action');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_valid(input($_POST, 'csrf'))) {
            throw new DomainException('A página expirou ou a foto excede o limite do servidor. Tente novamente.');
        }
        if ($activeAction === 'create') {
            $name = required_text(input($_POST, 'name'), 100, 'um nome');
            $joined = input($_POST, 'joined');
            if (!valid_month($joined)) {
                throw new DomainException('Selecione um mês de entrada válido.');
            }
            $photo = uploaded_photo($_FILES['photo'] ?? null);
            finance_write(static function (?string $last) use ($name, $joined, $photo): void {
                require_open_month($joined . '-01', $last);
                query('INSERT INTO people (name, joined_month, photo, photo_key) VALUES (?, ?, ?, ?)', [
                    $name, $joined . '-01', $photo, $photo === null ? null : bin2hex(random_bytes(16)),
                ]);
            });
            flash('Participante cadastrado.');
        } elseif ($activeAction === 'edit') {
            $id = id_from(input($_POST, 'id'));
            $name = required_text(input($_POST, 'name'), 100, 'um nome');
            $photo = uploaded_photo($_FILES['photo'] ?? null);
            if ($photo !== null || input($_POST, 'remove_photo') === '1') {
                query('UPDATE people SET name = ?, photo = ?, photo_key = ? WHERE id = ?', [
                    $name, $photo, $photo === null ? null : bin2hex(random_bytes(16)), $id,
                ]);
            } else {
                query('UPDATE people SET name = ? WHERE id = ?', [$name, $id]);
            }
            flash('Cadastro atualizado.');
        } elseif ($activeAction === 'archive') {
            $id = id_from(input($_POST, 'id'));
            $archive = input($_POST, 'inactive_from') ?: current_month();
            if (!valid_month($archive) || $archive < current_month()) {
                throw new DomainException('Escolha a competência atual ou uma competência futura para desativar.');
            }
            finance_write(static function () use ($archive, $id): void {
                $date = $archive . '-01';
                query('UPDATE people SET archived_month = ? WHERE id = ? AND archived_month IS NULL', [$date, $id]);
            });
            flash('Participante desativado a partir de ' . mb_strtolower(month_label($archive)) . '.');
        } elseif ($activeAction === 'restore') {
            $id = id_from(input($_POST, 'id'));
            finance_write(static function () use ($id): void {
                query('UPDATE people SET archived_month = NULL WHERE id = ?', [$id]);
            });
            flash('Participante reativado.');
        } else {
            throw new DomainException('Ação inválida.');
        }
        redirect($url);
    } catch (DomainException $exception) {
        http_response_code(422);
        $formError = ['type' => 'error', 'message' => $exception->getMessage()];
    }
}

$currentDate = current_month() . '-01';
$predicate = $viewInactive ? 'archived_month <= ?' : '(archived_month IS NULL OR archived_month > ?)';
$people = query("SELECT id, name, joined_month, archived_month, photo_key FROM people WHERE {$predicate} ORDER BY name, id", [$currentDate])->fetchAll(PDO::FETCH_ASSOC);
$defaultInactiveMonth = current_month();
page_start('Pessoas', 'admin');
admin_header('pessoas.php', $month);
?>
<main id="main" class="shell admin-main">
    <div class="admin-heading"><div><p class="eyebrow"><span class="section-index">02</span> CADASTRO DO GRUPO</p>
        <h1>Participantes<span>.</span></h1><p class="muted">Gerencie quem participa da cobrança e aparece no mural.</p></div></div>
    <?php notice($formError ?? take_flash()); ?>
    <div class="editor-grid">
        <section class="panel editor">
            <span class="metric-icon accent"><?= icon('people', 21) ?></span>
            <h2>Nova pessoa</h2><p class="muted">O nome e a foto aparecem no mural durante a participação no grupo.</p>
            <form method="post" enctype="multipart/form-data" class="stack-form">
                <?php csrf_field(); ?><input type="hidden" name="action" value="create">
                <label>Nome<input name="name" value="<?= h($activeAction === 'create' ? input($_POST, 'name') : '') ?>" maxlength="100" placeholder="Nome da pessoa" required></label>
                <label>Mês de entrada<input type="month" name="joined" value="<?= h($activeAction === 'create' && valid_month(input($_POST, 'joined')) ? input($_POST, 'joined') : $month) ?>" min="2000-01" max="2099-12" required></label>
                <label>Foto <span class="muted">(opcional)</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                <small class="muted">JPG, PNG ou WebP, até 5 MB.</small>
                <button class="button primary" type="submit"><?= icon('plus', 18) ?> Adicionar pessoa</button>
            </form>
        </section>
        <section class="panel editor catalog">
            <div class="catalog-heading"><div><p class="eyebrow">CADASTROS</p><h2><?= $viewInactive ? 'Pessoas desativadas' : 'Pessoas ativas' ?></h2></div><span class="group-count"><?= h(count($people)) ?></span></div>
            <div class="catalog-views">
                <a class="button <?= !$viewInactive ? 'primary' : 'quiet' ?>" href="pessoas.php?month=<?= h($month) ?>">Ativos</a>
                <a class="button <?= $viewInactive ? 'primary' : 'quiet' ?>" href="pessoas.php?month=<?= h($month) ?>&amp;view=inactive">Desativados</a>
            </div>
            <?php if (!$people): ?><p class="empty-state"><?= $viewInactive ? 'Nenhuma pessoa desativada.' : 'Nenhuma pessoa ativa cadastrada.' ?></p><?php endif; ?>
            <?php foreach ($people as $person): ?>
                <?php $editing = $activeAction === 'edit' && input($_POST, 'id') === (string) $person['id']; ?>
                <details class="record" <?= $editing ? 'open' : '' ?>>
                    <summary>
                        <span class="person-cell"><?php avatar($person); ?><span><strong><?= h($person['name']) ?></strong><small><?= $person['archived_month'] ? 'Desativado a partir de ' . h(mb_strtolower(month_label(substr($person['archived_month'], 0, 7)))) : 'Entrada em ' . h(mb_strtolower(month_label(substr($person['joined_month'], 0, 7)))) ?></small></span></span>
                        <span class="record-edit">Editar <?= icon('down', 16) ?></span>
                    </summary>
                    <div class="record-body">
                        <form method="post" enctype="multipart/form-data" class="stack-form">
                            <?php csrf_field(); ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= h($person['id']) ?>">
                            <label>Nome<input name="name" value="<?= h($editing ? input($_POST, 'name') : $person['name']) ?>" maxlength="100" required></label>
                            <label>Substituir foto<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                            <?php if ($person['photo_key']): ?><label class="check-label"><input type="checkbox" name="remove_photo" value="1"> Remover a foto atual</label><?php endif; ?>
                            <button class="button primary" type="submit">Salvar cadastro</button>
                        </form>
                        <form method="post" class="record-secondary">
                            <?php csrf_field(); ?><input type="hidden" name="id" value="<?= h($person['id']) ?>">
                            <?php if ($person['archived_month']): ?>
                                <button class="button" name="action" value="restore" type="submit">Reativar pessoa</button>
                                <small class="muted">A reativação volta a incluir a pessoa nas competências em aberto a partir da entrada.</small>
                            <?php else: ?>
                                <label class="inline-field">Desativar a partir de<input type="month" name="inactive_from" value="<?= h($defaultInactiveMonth) ?>" min="<?= h($defaultInactiveMonth) ?>" max="2099-12" required></label>
                                <button class="button danger" name="action" value="archive" type="submit" data-confirm="Desativar esta pessoa a partir da competência selecionada?">Desativar pessoa</button>
                                <small class="muted">A pessoa sai das listas a partir da competência escolhida. Os recebimentos já registrados ficam no histórico.</small>
                            <?php endif; ?>
                        </form>
                    </div>
                </details>
            <?php endforeach; ?>
        </section>
    </div>
</main>
<?php page_end(); ?>
