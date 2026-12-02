<?php

declare(strict_types=1);

require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ui.php';
start_session();
require_admin();

$month = month_from($_GET);
$date = $month . '-01';
$url = 'despesas.php?month=' . $month;
$formError = null;
$activeAction = input($_POST, 'action');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_valid(input($_POST, 'csrf'))) {
            throw new DomainException('A página expirou. Tente novamente.');
        }
        $message = finance_write(static function (?string $last) use ($activeAction, $date, $month): string {
            require_open_month($date, $last);
            $consolidated = expense_consolidation($date);
            if ($activeAction === 'consolidate') {
                if ($consolidated === null) {
                    query('INSERT INTO expense_consolidations (month, total_cents) VALUES (?, ?)', [$date, expense_total($date)]);
                }
                return 'Despesas consolidadas. O total está pronto para o fechamento do mês.';
            }
            if ($activeAction === 'reopen_expenses') {
                query('DELETE FROM expense_consolidations WHERE month = ?', [$date]);
                return 'Despesas reabertas para edição.';
            }
            if ($consolidated !== null) {
                throw new DomainException('Reabra as despesas desta competência para alterar os lançamentos.');
            }
            if ($activeAction === 'clone') {
                if (!valid_month(shift_month($month, -1))) {
                    throw new DomainException('Não há competência anterior disponível.');
                }
                $cloned = clone_expenses($month);
                return match ($cloned) {
                    0 => 'Nenhuma despesa recorrente nova no mês anterior.',
                    1 => '1 despesa recorrente clonada.',
                    default => $cloned . ' despesas recorrentes clonadas.',
                };
            }
            if ($activeAction === 'create' || $activeAction === 'edit') {
                $description = required_text(input($_POST, 'description'), 120, 'uma descrição');
                $cents = cents_from(input($_POST, 'amount'));
                $quantity = quantity_from(input($_POST, 'quantity'));
                $recurring = (int) (input($_POST, 'recurring') === '1');
                if ($activeAction === 'create') {
                    query('INSERT INTO expenses (month, series_key, description, cents, quantity, recurring) VALUES (?, ?, ?, ?, ?, ?)', [
                        $date, bin2hex(random_bytes(16)), $description, $cents, $quantity, $recurring,
                    ]);
                    return 'Despesa adicionada.';
                }
                query('UPDATE expenses SET description = ?, cents = ?, quantity = ?, recurring = ? WHERE id = ? AND month = ?', [
                    $description, $cents, $quantity, $recurring, id_from(input($_POST, 'id')), $date,
                ]);
                return 'Despesa atualizada.';
            }
            if ($activeAction === 'delete') {
                query('DELETE FROM expenses WHERE id = ? AND month = ?', [id_from(input($_POST, 'id')), $date]);
                return 'Despesa excluída.';
            }
            throw new DomainException('Ação inválida.');
        });
        flash($message);
        redirect($url);
    } catch (DomainException $exception) {
        http_response_code(422);
        $formError = ['type' => 'error', 'message' => $exception->getMessage()];
    }
}

$expenses = query('SELECT id, description, cents, quantity, cents * quantity AS subtotal, recurring FROM expenses WHERE month = ? ORDER BY id DESC', [$date])->fetchAll(PDO::FETCH_ASSOC);
$total = (int) array_sum(array_column($expenses, 'subtotal'));
$lastClosed = last_closed_month();
$locked = $lastClosed !== null && $date <= $lastClosed;
$consolidated = expense_consolidation($date);
$editable = !$locked && $consolidated === null;
page_start('Despesas', 'admin');
admin_header('despesas.php', $month);
?>
<main id="main" class="shell admin-main">
    <div class="admin-heading"><div><p class="eyebrow"><span class="section-index">03</span> DESPESAS DO GRUPO</p>
        <h1>Despesas mensais<span>.</span></h1><p class="muted">Registre os itens comprados, seus preços unitários e quantidades.</p></div>
        <?php month_picker($month); ?>
    </div>
    <?php notice($formError ?? take_flash()); ?>
    <div class="<?= $editable ? 'editor-grid' : '' ?>">
        <?php if ($editable): ?>
        <section class="panel editor">
            <span class="metric-icon accent"><?= icon('receipt', 21) ?></span>
            <h2>Nova despesa</h2><p class="muted">Adicione um custo para <?= h(mb_strtolower(month_label($month))) ?>.</p>
            <form method="post" class="stack-form" data-expense-form>
                <?php csrf_field(); ?><input type="hidden" name="action" value="create">
                <label>Descrição<input name="description" value="<?= h($activeAction === 'create' ? input($_POST, 'description') : '') ?>" maxlength="120" placeholder="Ex.: Internet" required></label>
                <div class="expense-fields">
                    <label>Preço unitário (R$)<input name="amount" value="<?= h($activeAction === 'create' ? input($_POST, 'amount') : '') ?>" inputmode="decimal" maxlength="10" placeholder="0,00" required></label>
                    <label>Quantidade<input name="quantity" type="number" min="1" max="9999" step="1" value="<?= h($activeAction === 'create' ? input($_POST, 'quantity') : '1') ?>" required></label>
                </div>
                <p class="expense-subtotal muted" data-subtotal hidden>Subtotal <strong>R$ 0,00</strong></p>
                <label class="check-label"><input type="checkbox" name="recurring" value="1" <?= $activeAction === 'create' && input($_POST, 'recurring') === '1' ? 'checked' : '' ?>> Despesa recorrente</label>
                <button class="button primary" type="submit"><?= icon('plus', 18) ?> Adicionar despesa</button>
            </form>
        </section>
        <?php endif; ?>
        <section class="panel editor catalog">
            <div class="catalog-heading"><div><p class="eyebrow">TOTAL DO MÊS</p><h2><?= h(money($total)) ?></h2></div><span class="group-count"><?= h(count($expenses)) ?></span></div>
            <?php if ($locked || $consolidated !== null): ?>
                <p class="notice"><?= $locked ? 'Competência bloqueada pelo fechamento. Os lançamentos estão disponíveis para consulta.' : 'Despesas consolidadas. Você pode seguir para o fechamento no Controle mensal.' ?></p>
                <?php if (!$locked): ?>
                    <form method="post" class="clone-form"><?php csrf_field(); ?>
                        <button class="button" name="action" value="reopen_expenses" type="submit">Reabrir despesas</button>
                        <a class="button quiet" href="controle.php?month=<?= h($month) ?>">Ir para o fechamento <?= icon('arrow', 16) ?></a>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <form method="post" class="clone-form"><?php csrf_field(); ?>
                    <?php if (valid_month(shift_month($month, -1))): ?>
                        <button class="button" name="action" value="clone" type="submit" title="Copiar os itens recorrentes que ainda não foram clonados"><?= icon('copy', 17) ?> Clonar mês anterior</button>
                    <?php endif; ?>
                    <button class="button primary" name="action" value="consolidate" type="submit" data-confirm="Consolidar as despesas desta competência e confirmar o total?"><?= icon('check', 16) ?> Consolidar despesas</button>
                </form>
            <?php endif; ?>
            <?php if (!$expenses): ?><p class="empty-state">Nenhuma despesa registrada nesta competência.</p><?php endif; ?>
            <?php foreach ($expenses as $expense): ?>
                <?php $editing = $activeAction === 'edit' && input($_POST, 'id') === (string) $expense['id']; ?>
                <?= !$editable ? '<div class="record expense-readonly">' : '<details class="record"' . ($editing ? ' open' : '') . '><summary>' ?>
                        <span class="person-cell"><span class="metric-icon accent"><?= icon('receipt', 18) ?></span><span><strong><?= h($expense['description']) ?></strong><small><?= h($expense['quantity']) ?> × <?= h(money($expense['cents'])) ?> · <?= $expense['recurring'] ? 'Recorrente' : 'Pontual' ?></small></span></span>
                        <span class="expense-value"><?= h(money($expense['subtotal'])) ?> <?= $editable ? icon('down', 16) : '' ?></span>
                <?php if (!$editable): ?>
                    </div>
                <?php else: ?>
                    </summary>
                    <div class="record-body">
                        <form method="post" class="stack-form" data-expense-form>
                            <?php csrf_field(); ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= h($expense['id']) ?>">
                            <label>Descrição<input name="description" value="<?= h($editing ? input($_POST, 'description') : $expense['description']) ?>" maxlength="120" required></label>
                            <div class="expense-fields">
                                <label>Preço unitário (R$)<input name="amount" value="<?= h($editing ? input($_POST, 'amount') : number_format($expense['cents'] / 100, 2, ',', '')) ?>" inputmode="decimal" maxlength="10" required></label>
                                <label>Quantidade<input name="quantity" type="number" min="1" max="9999" step="1" value="<?= h($editing ? input($_POST, 'quantity') : $expense['quantity']) ?>" required></label>
                            </div>
                            <p class="expense-subtotal muted" data-subtotal hidden>Subtotal <strong>R$ 0,00</strong></p>
                            <label class="check-label"><input type="checkbox" name="recurring" value="1" <?= ($editing ? input($_POST, 'recurring') === '1' : (bool) $expense['recurring']) ? 'checked' : '' ?>> Despesa recorrente</label>
                            <button class="button primary" type="submit">Salvar despesa</button>
                        </form>
                        <form method="post" class="record-secondary"><?php csrf_field(); ?><input type="hidden" name="id" value="<?= h($expense['id']) ?>">
                            <button class="button danger" name="action" value="delete" type="submit" data-confirm="Excluir esta despesa? O saldo da competência será recalculado.">Excluir despesa</button>
                        </form>
                    </div>
                    </details>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    </div>
</main>
<?php page_end(); ?>
