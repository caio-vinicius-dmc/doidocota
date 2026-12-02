<?php

declare(strict_types=1);

require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ui.php';
start_session();
require_admin();

$month = month_from($_GET);
$date = $month . '-01';
$data = ledger($month);
$people = visible_participants($data['people']);
$last = last_closed_month();
$locked = $last !== null && $date <= $last;
$available = contributions_available();
$selectedId = input($_GET, 'person');
$error = null;
$submitted = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedId = input($_POST, 'person');
    try {
        if (!csrf_valid(input($_POST, 'csrf'))) {
            throw new DomainException('A página expirou. Tente novamente.');
        }
        $person = id_from($selectedId);
        $action = input($_POST, 'action');
        if ($action === 'save') {
            $names = $_POST['description'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            if (!is_array($names) || !is_array($quantities) || !array_is_list($names) || !array_is_list($quantities)
                || count($names) !== count($quantities) || count($names) > 20) {
                throw new DomainException('Confira os produtos e as quantidades informados.');
            }
            foreach ($names as $index => $name) {
                $submitted[] = ['description' => is_string($name) ? trim($name) : '', 'quantity' => is_string($quantities[$index]) ? trim($quantities[$index]) : ''];
            }
        }
        finance_write(static function (?string $closed) use ($date, $month, $person, $action, $submitted): void {
            require_open_month($date, $closed);
            if ($action === 'save') {
                save_product_contribution($month, $person, $submitted);
            } elseif ($action === 'remove') {
                record_payment_status($month, $person, 'em_dia');
            } else {
                throw new DomainException('Ação inválida.');
            }
        });
        flash($action === 'save' ? 'Contribuição registrada. A cota foi cumprida com os produtos informados.' : 'Contribuição removida. A cota voltou a ficar pendente.');
        redirect('contribuicoes.php?month=' . $month . '&person=' . $person);
    } catch (DomainException $exception) {
        http_response_code(422);
        $error = ['type' => 'error', 'message' => $exception->getMessage()];
    }
}

$selected = null;
foreach ($people as $person) {
    if ((string) $person['id'] === $selectedId) {
        $selected = $person;
        break;
    }
}
$deliveries = month_contributions($month);
$selectedItems = $selected ? ($deliveries[$selected['id']] ?? []) : [];
$formItems = $error && $submitted ? $submitted : ($selectedItems ?: [['description' => '', 'quantity' => '1']]);

page_start('Contribuições em produtos', 'admin');
admin_header('controle.php', $month);
?>
<main id="main" class="shell admin-main">
    <div class="admin-heading">
        <div><p class="eyebrow"><span class="section-index"><?= icon('gift', 16) ?></span> COTAS CUMPRIDAS</p>
            <h1>Contribuições<span>.</span></h1><p class="muted">Registre os produtos entregues no lugar do pagamento da cota.</p>
        </div>
        <?php month_picker($month); ?>
    </div>
    <?php notice($error ?? take_flash()); ?>
    <div class="contribution-toolbar">
        <a class="button quiet" href="controle.php?month=<?= h($month) ?>"><?= icon('left', 16) ?> Voltar ao controle</a>
        <form method="get" class="contribution-select">
            <input type="hidden" name="month" value="<?= h($month) ?>">
            <label for="contribution-person">Participante</label>
            <select id="contribution-person" name="person" required>
                <option value="">Escolha a pessoa</option>
                <?php foreach ($people as $person): ?>
                    <option value="<?= h($person['id']) ?>" <?= (string) $person['id'] === $selectedId ? 'selected' : '' ?>><?= h($person['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button" type="submit">Abrir</button>
        </form>
    </div>
    <?php if (!$available): ?>
        <p class="notice">Importe o schema.sql atualizado no banco do site para habilitar as contribuições em produtos.</p>
    <?php elseif ($selected): ?>
        <section class="panel editor" aria-labelledby="contribution-title">
            <div class="catalog-heading">
                <div class="person-cell"><?php avatar($selected); ?><div><h2 id="contribution-title"><?= h($selected['name']) ?></h2><p class="muted"><?= h(month_label($month)) ?></p></div></div>
                <?php badge($selected['status']); ?>
            </div>
            <?php if ($locked): ?>
                <p class="notice">Competência fechada. Os itens ficam disponíveis para consulta.</p>
                <?php if (!$selectedItems): ?><p class="empty-state">Esta pessoa não tem produtos registrados neste mês.</p><?php endif; ?>
                <ul class="delivery-items">
                    <?php foreach ($selectedItems as $item): ?><li><span><?= h($item['description']) ?></span><strong><?= h($item['quantity']) ?> un.</strong></li><?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted">A entrega aprovada cumpre a cota integral da competência. Informe a embalagem no nome do produto, como “Café — pacote de 500 g”.</p>
                <form method="post" class="stack-form" data-contribution-form>
                    <?php csrf_field(); ?><input type="hidden" name="person" value="<?= h($selected['id']) ?>">
                    <div data-contribution-rows>
                        <?php foreach ($formItems as $item): ?>
                            <div class="contribution-item">
                                <label>Produto<input name="description[]" value="<?= h($item['description']) ?>" maxlength="120" required placeholder="Ex.: Café — pacote de 500 g"></label>
                                <label>Quantidade<input name="quantity[]" type="number" min="1" max="9999" step="1" value="<?= h($item['quantity']) ?>" required></label>
                                <button class="button quiet" type="button" data-remove-item hidden aria-label="Remover item">×</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="contribution-actions">
                        <button class="button" type="button" data-add-item hidden><?= icon('plus', 16) ?> Adicionar produto</button>
                        <button class="button primary" name="action" value="save" type="submit"><?= icon('check', 17) ?> Confirmar contribuição</button>
                    </div>
                    <template data-contribution-template>
                        <div class="contribution-item">
                            <label>Produto<input name="description[]" maxlength="120" required placeholder="Ex.: Café — pacote de 500 g"></label>
                            <label>Quantidade<input name="quantity[]" type="number" min="1" max="9999" step="1" value="1" required></label>
                            <button class="button quiet" type="button" data-remove-item aria-label="Remover item">×</button>
                        </div>
                    </template>
                </form>
                <?php if ($selectedItems): ?>
                    <form method="post" class="record-secondary">
                        <?php csrf_field(); ?><input type="hidden" name="person" value="<?= h($selected['id']) ?>">
                        <button class="button danger" name="action" value="remove" type="submit" data-confirm="Remover esta contribuição e deixar a cota pendente?">Remover contribuição</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <p class="admin-note">Escolha um participante para registrar uma entrega ou corrigir os itens de uma contribuição.</p>
    <?php endif; ?>
    <section class="panel editor contribution-catalog" aria-labelledby="deliveries-title">
        <div class="catalog-heading"><h2 id="deliveries-title">Entregas da competência</h2></div>
        <?php $deliveryCount = 0; ?>
        <?php foreach ($people as $person): ?>
            <?php if ($person['status'] !== 'contribuiu' || empty($deliveries[$person['id']])) { continue; } ?>
            <?php $deliveryCount++; ?>
            <article class="delivery-record">
                <div class="catalog-heading"><div class="person-cell"><?php avatar($person); ?><strong><?= h($person['name']) ?></strong></div>
                    <a class="button quiet" href="?month=<?= h($month) ?>&amp;person=<?= h($person['id']) ?>"><?= $locked ? 'Ver itens' : 'Editar itens' ?></a>
                </div>
                <ul class="delivery-items">
                    <?php foreach ($deliveries[$person['id']] as $item): ?><li><span><?= h($item['description']) ?></span><strong><?= h($item['quantity']) ?> un.</strong></li><?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
        <?php if (!$deliveryCount): ?><p class="empty-state">Nenhuma contribuição em produtos entre os participantes ativos desta competência.</p><?php endif; ?>
    </section>
</main>
<?php page_end(); ?>
