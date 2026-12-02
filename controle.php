<?php

declare(strict_types=1);

$json = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
if ($json) {
    define('JSON_RESPONSE', true);
}
require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ui.php';
start_session();
require_admin($json);

$month = month_from($_GET);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $month = input($_POST, 'month');
    try {
        if (!csrf_valid(input($_POST, 'csrf'))) {
            if ($json) {
                json_response(403, ['message' => 'A página expirou. Recarregue para continuar.']);
            }
            throw new DomainException('A página expirou. Recarregue para continuar.');
        }
        if (!valid_month($month)) {
            throw new DomainException('Selecione uma competência válida.');
        }
        $action = $json ? 'status' : (input($_POST, 'action') ?: 'status');
        $date = $month . '-01';
        $status = input($_POST, 'status');
        $result = finance_write(static function (?string $last) use ($action, $date, $month, $status, $json): array|string {
            if ($action === 'reopen') {
                reopen_month($date, $last);
                return 'Mês reaberto. O saldo será transferido novamente no próximo fechamento.';
            }
            require_open_month($date, $last);
            if ($action === 'quota') {
                save_quota($date, cents_from(input($_POST, 'quota')));
                return 'Valor da cota salvo a partir da competência selecionada.';
            }
            if ($action === 'due_date') {
                save_due_date($month, input($_POST, 'due_date'));
                return 'Vencimento salvo para a competência selecionada.';
            }
            if ($action === 'close') {
                close_month($month, $last);
                return 'Mês fechado. O saldo está disponível para a próxima competência.';
            }
            if ($action !== 'status' || !isset(STATUSES[$status])) {
                throw new DomainException('Selecione um status válido.');
            }
            $person = id_from(input($_POST, 'person'));
            if ($status === 'contribuiu' && contributions_available() && !query(
                'SELECT 1 FROM monthly_contribution_items WHERE month = ? AND person_id = ? LIMIT 1',
                [$date, $person]
            )->fetchColumn()) {
                return ['contribution_url' => 'contribuicoes.php?month=' . $month . '&person=' . $person];
            }
            record_payment_status($month, $person, $status);
            return $json ? ledger($month) : 'Status atualizado.';
        });
        if (is_array($result) && isset($result['contribution_url'])) {
            if ($json) {
                json_response(422, ['message' => 'Cadastre os produtos e as quantidades na tela Contribuições.'] + $result);
            }
            redirect($result['contribution_url']);
        }
        if ($json) {
            $shares = [];
            $effectiveStatus = $status;
            foreach ($result['people'] as $person) {
                $shares[$person['id']] = $person['status'] === 'isento' || $result['legacy'] || $result['quota'] !== null ? money($person['share']) : '—';
                if ((string) $person['id'] === input($_POST, 'person')) {
                    $effectiveStatus = $person['status'];
                }
            }
            json_response(200, ['status' => $effectiveStatus, 'label' => STATUSES[$effectiveStatus], 'metrics' => metrics($result), 'counts' => participant_counts(visible_participants($result['people'])), 'shares' => $shares]);
        }
        flash($result);
    } catch (DomainException $exception) {
        if ($json) {
            json_response(422, ['message' => $exception->getMessage()]);
        }
        flash($exception->getMessage(), 'error');
    }
    redirect('controle.php?month=' . (valid_month($month) ? $month : current_month()));
}

$ledger = ledger($month);
$date = $month . '-01';
$lastClosed = last_closed_month();
$locked = $lastClosed !== null && $date <= $lastClosed;
$earlier = !$locked && $month <= current_month() ? earlier_open_month($date, $lastClosed) : null;
$hasQuota = $ledger['quota'] !== null || $ledger['legacy'];
$visiblePeople = visible_participants($ledger['people']);
$visibleCounts = participant_counts($visiblePeople);
$hasContributions = contributions_available();
$dueDatesAvailable = due_dates_available();
$availableStatuses = STATUSES;
unset($availableStatuses['contribuiu']);
if ($ledger['due_date'] !== null) {
    $pendingStatus = pending_status('em_dia', $ledger['due_date'], date('Y-m-d'));
    unset($availableStatuses[$pendingStatus === 'em_dia' ? 'devendo' : 'em_dia']);
}
$lastDay = (new DateTimeImmutable($date))->format('Y-m-t');
$metricItems = [
    'collected' => ['wallet', 'pago', 'Total arrecadado', 'Cotas marcadas como pagas'],
    'spent' => ['receipt', 'devendo', 'Total comprado', 'Preço unitário × quantidade'],
    'net' => ['grid', 'accent', 'Resultado do mês', 'Arrecadado menos compras'],
    'opening' => ['arrow', 'accent', 'Saldo anterior', 'Saldo do último fechamento anterior'],
    'balance' => ['wallet', 'pago', 'Saldo de caixa', 'Saldo anterior mais resultado do mês'],
    'pending' => ['clock', 'em_dia', 'Cotas em aberto', 'Valores ainda aguardando pagamento'],
];
$values = metrics($ledger);
page_start('Controle mensal', 'admin');
admin_header('controle.php', $month);
?>
<main class="shell admin-main" id="main">
    <div class="admin-heading">
        <div><p class="eyebrow"><span class="section-index">01</span> VISÃO FINANCEIRA</p><h1>Controle mensal<span>.</span></h1>
            <p class="muted">Acompanhe os pagamentos e atualize a situação das cotas.</p></div>
        <?php month_picker($month); ?>
    </div>
    <section class="panel contribution-summary" aria-labelledby="contributions-title">
        <span class="metric-icon contribuiu"><?= icon('gift', 21) ?></span>
        <div><h2 id="contributions-title">Contribuições em produtos</h2>
            <strong data-metric="contribution_units"><?= h($values['contribution_units']) ?></strong>
            <p class="muted"><span data-metric="contribution_people"><?= h($values['contribution_people']) ?></span> · Cotas cumpridas com entregas de produtos.</p>
        </div>
        <a class="button" href="contribuicoes.php?month=<?= h($month) ?>">Registrar produtos <?= icon('arrow', 16) ?></a>
    </section>
    <?php notice(take_flash()); ?>
    <div class="metrics finance-metrics" aria-label="Indicadores da competência">
        <?php foreach ($metricItems as $key => [$symbol, $color, $title, $detail]): ?>
            <section class="panel metric">
                <span class="metric-icon <?= h($color) ?>"><?= icon($symbol, 20) ?></span>
                <h2><?= h($title) ?></h2><strong data-metric="<?= h($key) ?>"><?= h($values[$key]) ?></strong><span><?= h($detail) ?></span>
            </section>
        <?php endforeach; ?>
    </div>
    <div class="finance-tools">
        <section class="panel finance-tool" aria-labelledby="quota-title">
            <div><p class="eyebrow">COBRANÇA POR PESSOA</p><h2 id="quota-title">Cota e vencimento</h2>
                <p class="muted"><?= $ledger['legacy'] ? 'Competência migrada com o rateio original.' : ($hasQuota ? 'Cota vigente de ' . h(money($ledger['quota'])) . ' por pessoa.' : 'Defina o valor para começar a registrar pagamentos.') ?></p>
                <?php if ($dueDatesAvailable): ?>
                    <p class="muted"><?= $ledger['due_date'] !== null ? 'Vencimento em ' . h((new DateTimeImmutable($ledger['due_date']))->format('d/m/Y')) . '.' : 'Defina o vencimento para classificar automaticamente as cotas pendentes.' ?></p>
                <?php endif; ?>
            </div>
            <?php if (!$locked): ?>
                <form method="post" class="finance-form">
                    <?php csrf_field(); ?><input type="hidden" name="month" value="<?= h($month) ?>">
                    <label>Novo valor em reais<input name="quota" inputmode="decimal" maxlength="10" placeholder="35,00" value="<?= h($ledger['quota'] !== null ? number_format($ledger['quota'] / 100, 2, ',', '') : '') ?>" required></label>
                    <button class="button primary" name="action" value="quota" type="submit">Salvar cota</button>
                </form>
                <small class="muted">O valor vale a partir do mês selecionado e preserva os pagamentos já registrados.</small>
                <?php if ($dueDatesAvailable): ?>
                    <form method="post" class="finance-form">
                        <?php csrf_field(); ?><input type="hidden" name="month" value="<?= h($month) ?>">
                        <label>Vencimento desta competência<input name="due_date" type="date" value="<?= h($ledger['due_date']) ?>" min="<?= h($date) ?>" max="<?= h($lastDay) ?>" required></label>
                        <button class="button" name="action" value="due_date" type="submit">Salvar vencimento</button>
                    </form>
                    <small class="muted">Em dia até o vencimento. Devendo a partir do dia seguinte, enquanto o pagamento estiver pendente.</small>
                <?php else: ?>
                    <p class="notice">Importe o schema.sql atualizado no banco do site para habilitar os vencimentos mensais.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <section class="panel finance-tool" aria-labelledby="close-title">
            <div><p class="eyebrow"><?= $ledger['closed'] ? 'COMPETÊNCIA FECHADA' : ($locked ? 'COMPETÊNCIA BLOQUEADA' : 'CONFERÊNCIA DO CAIXA') ?></p><h2 id="close-title">Fechamento do mês</h2></div>
            <?php if ($ledger['closed']): ?>
                <p class="muted">Saldo transferido para a próxima competência de <strong><?= h(money($ledger['balance'])) ?></strong>.</p>
            <?php elseif ($locked): ?>
                <p class="muted">Há um fechamento posterior a esta competência.</p>
            <?php elseif ($earlier): ?>
                <p class="muted">Conclua primeiro <a class="text-link" href="?month=<?= h($earlier) ?>"><?= h(mb_strtolower(month_label($earlier))) ?></a>, que tem lançamentos em aberto.</p>
            <?php elseif ($month > current_month()): ?>
                <p class="muted">O fechamento ficará disponível quando a competência começar.</p>
            <?php elseif (!$ledger['consolidated']): ?>
                <p class="muted">Consolide as compras em <a class="text-link" href="despesas.php?month=<?= h($month) ?>">Despesas</a> para liberar o fechamento.</p>
            <?php else: ?>
                <p class="muted">O fechamento registra o saldo atual e o leva para a próxima competência.</p>
            <?php endif; ?>
            <?php if ($ledger['closed'] && $date === $lastClosed): ?>
                <form method="post">
                    <?php csrf_field(); ?><input type="hidden" name="month" value="<?= h($month) ?>">
                    <button class="button" name="action" value="reopen" type="submit" data-confirm="Reabrir o último fechamento e recalcular o saldo transferido?">Reabrir último fechamento</button>
                </form>
            <?php elseif (!$locked && !$earlier && $month <= current_month() && $hasQuota && $ledger['consolidated']): ?>
                <form method="post">
                    <?php csrf_field(); ?><input type="hidden" name="month" value="<?= h($month) ?>">
                    <button class="button primary" name="action" value="close" type="submit" data-confirm="Fechar a competência e transferir o saldo de caixa?"><?= icon('lock', 16) ?> Fechar mês</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
    <section class="panel management" aria-labelledby="payments-title" data-payments>
        <div class="management-head">
            <div><p class="eyebrow"><?= h(mb_strtoupper(month_label($month))) ?></p><h2 id="payments-title">Cotas dos participantes</h2>
            <p class="muted"><?= $locked ? 'Consulte os valores e os status desta competência.' : 'Atualize a situação das cotas ao confirmar pagamentos.' ?></p></div>
            <?php if ($visiblePeople): ?>
                <label class="search" hidden data-search-label><?= icon('search', 18) ?><input type="search" data-search placeholder="Buscar participante" aria-label="Buscar participante"></label>
            <?php endif; ?>
        </div>
        <?php if ($visiblePeople): ?>
            <div class="filter-bar" data-filters hidden>
                <button type="button" class="filter" data-filter="all" aria-pressed="true">Todos <b><?= h(count($visiblePeople)) ?></b></button>
                <?php foreach (STATUSES as $key => $label): ?>
                    <button type="button" class="filter" data-filter="<?= h($key) ?>" aria-pressed="false"><i class="dot <?= h($key) ?>"></i><?= h($label) ?> <b data-count="<?= h($key) ?>"><?= h($visibleCounts[$key]) ?></b></button>
                <?php endforeach; ?>
            </div>
            <div class="payment-list">
                <div class="payment-head" aria-hidden="true"><span>PARTICIPANTE</span><span>COTA</span><span><?= $locked ? 'STATUS' : 'ATUALIZAR STATUS' ?></span></div>
                <?php foreach ($visiblePeople as $person): ?>
                    <form class="payment-row" method="post" action="controle.php" data-person="<?= h($person['name']) ?>" data-status="<?= h($person['status']) ?>">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="month" value="<?= h($month) ?>">
                        <input type="hidden" name="person" value="<?= h($person['id']) ?>">
                        <div class="person-cell"><?php avatar($person); ?><span><strong><?= h($person['name']) ?></strong><small data-person-status><?= h(STATUSES[$person['status']]) ?><?= $person['registered'] ? '' : ' · padrão' ?></small></span></div>
                        <strong class="row-share" data-share="<?= h($person['id']) ?>"><?= $hasQuota || $person['status'] === 'isento' ? h(money($person['share'])) : '—' ?></strong>
                        <?php if ($locked): ?>
                            <div class="readonly-status"><?php badge($person['status']); ?>
                                <?php if ($person['status'] === 'contribuiu'): ?><a class="text-link" href="contribuicoes.php?month=<?= h($month) ?>&amp;person=<?= h($person['id']) ?>">Ver itens</a><?php endif; ?>
                            </div>
                        <?php else: ?>
                        <div class="status-toggle" role="group" aria-label="Status de <?= h($person['name']) ?>">
                            <?php foreach ($availableStatuses as $key => $label): ?>
                                <button type="submit" name="status" value="<?= h($key) ?>" class="<?= h($key) ?>" aria-pressed="<?= $person['status'] === $key ? 'true' : 'false' ?>"
                                    <?= $person['status'] === 'contribuiu' ? 'data-confirm="Substituir a contribuição em produtos por este status? Os itens registrados para a pessoa neste mês serão removidos."' : '' ?>>
                                    <i class="dot <?= h($key) ?>"></i><?= h($label) ?>
                                </button>
                            <?php endforeach; ?>
                            <?php if ($hasContributions): ?>
                                <a class="contribuiu" href="contribuicoes.php?month=<?= h($month) ?>&amp;person=<?= h($person['id']) ?>" data-product-link <?= $person['status'] === 'contribuiu' ? 'aria-current="true"' : '' ?>><?= icon('gift', 13) ?> Produtos</a>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </form>
                <?php endforeach; ?>
            </div>
            <p class="empty-state padded" data-no-results hidden>Nenhum participante corresponde à busca.</p>
        <?php else: ?>
            <div class="empty-state padded"><p>Nenhum participante nesta competência.</p><a class="button primary" href="pessoas.php?month=<?= h($month) ?>"><?= icon('plus', 16) ?> Cadastrar participantes</a></div>
        <?php endif; ?>
    </section>
    <p class="admin-note"><?= icon('spark', 16) ?> Para cumprir a cota com produtos, clique em Produtos na linha da pessoa e cadastre os itens e as quantidades. Pago registra dinheiro no caixa.</p>
    <div class="toast" role="status" data-toast hidden></div>
</main>
<?php page_end(); ?>
