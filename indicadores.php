<?php

declare(strict_types=1);

require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ui.php';
start_session();
require_admin();

$month = month_from($_GET);
$series = [];
$ceiling = 0;
for ($offset = -5; $offset <= 0; $offset++) {
    $period = shift_month($month, $offset);
    if (!valid_month($period)) {
        continue;
    }
    $periodData = ledger($period);
    $series[$period] = array_intersect_key($periodData, array_flip(['collected', 'spent', 'net', 'balance', 'closed', 'contribution_units']));
    $ceiling = max($ceiling, $periodData['collected'], $periodData['spent']);
}
$data = $periodData;
$ceiling = max(400, (int) ceil($ceiling / 400) * 400);
$counts = $data['counts'];
$total = array_sum($counts);
$eligible = $total - $counts['isento'];
$hasQuota = $data['quota'] !== null || $data['legacy'];
$fulfilled = $counts['pago'] + $counts['contribuiu'];
$paymentRate = $eligible && $hasQuota ? number_format($fulfilled * 100 / $eligible, 0, ',', '.') . '%' : '—';
$items = query(
    'SELECT description, SUM(cents * quantity) AS subtotal
       FROM expenses WHERE month = ?
      GROUP BY description ORDER BY subtotal DESC, description LIMIT 5',
    [$month . '-01']
)->fetchAll(PDO::FETCH_ASSOC);
$summary = [
    ['wallet', 'pago', 'Arrecadado', money($data['collected']), 'Cotas marcadas como pagas'],
    ['receipt', 'em_dia', 'Despesas', money($data['spent']), 'Total de compras da competência'],
    ['chart', $data['net'] < 0 ? 'devendo' : 'pago', 'Resultado do mês', money($data['net']), 'Arrecadado menos despesas'],
    ['gift', 'contribuiu', 'Produtos entregues', $data['contribution_units'] . ' un.', $data['contribution_people'] . ($data['contribution_people'] === 1 ? ' cota cumprida com produtos' : ' cotas cumpridas com produtos')],
    ['check', 'accent', 'Cotas cumpridas', $paymentRate, $eligible && $hasQuota ? $fulfilled . ' de ' . $eligible . ' cotas cumpridas' : 'Aguardando cotas com cobrança'],
];
$label = month_label($month);

page_start('Indicadores', 'admin');
admin_header('indicadores.php', $month);
?>
<main id="main" class="shell admin-main">
    <div class="admin-heading">
        <div><p class="eyebrow"><span class="section-index">05</span> VISÃO FINANCEIRA</p>
            <h1>Indicadores<span>.</span></h1>
            <p class="muted">Compare as competências e acompanhe pagamentos, compras e saldo.</p>
        </div>
        <?php month_picker($month); ?>
    </div>

    <section class="report-metrics" aria-label="Resumo de <?= h($label) ?>">
        <?php foreach ($summary as [$symbol, $tone, $title, $value, $detail]): ?>
            <article class="panel report-metric">
                <span class="metric-icon <?= h($tone) ?>"><?= icon($symbol, 18) ?></span>
                <div><h2><?= h($title) ?></h2><strong><?= h($value) ?></strong><p><?= h($detail) ?></p></div>
            </article>
        <?php endforeach; ?>
    </section>

    <div class="report-charts">
        <section class="panel report-panel" aria-labelledby="trend-title">
            <header class="report-heading">
                <div><p class="eyebrow">ARRECADADO × DESPESAS</p><h2 id="trend-title">Evolução mensal</h2></div>
                <span class="report-pill"><?= h(count($series)) ?> competências</span>
            </header>
            <div class="report-legend">
                <span><i class="dot pago"></i>Arrecadado</span><span><i class="dot em_dia"></i>Despesas</span>
            </div>
            <div class="trend-chart" aria-hidden="true">
                <div class="trend-axis">
                    <?php for ($mark = 4; $mark >= 0; $mark--): ?>
                        <span><?= h(money(intdiv($ceiling, 4) * $mark)) ?></span>
                    <?php endfor; ?>
                </div>
                <div class="trend-periods">
                    <?php foreach ($series as $period => $values): ?>
                        <div class="trend-period<?= $period === $month ? ' selected' : '' ?>">
                            <div class="trend-bars" title="<?= h(month_label($period) . ' · Arrecadado ' . money($values['collected']) . ' · Despesas ' . money($values['spent'])) ?>">
                                <?php foreach (['collected' => 'pago', 'spent' => 'em_dia'] as $key => $tone): ?>
                                    <?php $height = (int) round($values[$key] / $ceiling * 1000); ?>
                                    <svg class="trend-bar <?= h($tone) ?>" viewBox="0 0 20 1000" preserveAspectRatio="none">
                                        <rect x="0" y="<?= h(1000 - $height) ?>" width="20" height="<?= h($height) ?>"/>
                                    </svg>
                                <?php endforeach; ?>
                            </div>
                            <time datetime="<?= h($period) ?>"><?= h(mb_substr(MONTH_NAMES[(int) substr($period, 5)], 0, 3)) ?></time>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="panel report-panel" aria-labelledby="status-title">
            <header class="report-heading">
                <div><p class="eyebrow"><?= h(mb_strtoupper($label)) ?></p><h2 id="status-title">Situação das cotas</h2></div>
            </header>
            <div class="report-status">
                <div class="report-donut" aria-hidden="true">
                    <svg viewBox="0 0 120 120">
                        <circle class="ring-track" cx="60" cy="60" r="48"/>
                        <?php $progress = 0.0; ?>
                        <?php foreach ($counts as $key => $count): ?>
                            <?php if ($count === 0) { continue; } ?>
                            <?php $slice = $count * 100 / $total; ?>
                            <circle class="<?= h($key) ?>" cx="60" cy="60" r="48" pathLength="100"
                                transform="rotate(-90 60 60)" stroke-dasharray="<?= h(number_format($slice, 3, '.', '')) ?> 100"
                                stroke-dashoffset="<?= h(number_format(-$progress, 3, '.', '')) ?>"/>
                            <?php $progress += $slice; ?>
                        <?php endforeach; ?>
                    </svg>
                    <div><strong><?= h($total) ?></strong><span><?= $total === 1 ? 'participante' : 'participantes' ?></span></div>
                </div>
                <ul class="report-status-list">
                    <?php foreach (STATUSES as $key => $status): ?>
                        <li><span><i class="dot <?= h($key) ?>"></i><?= h($status) ?></span><strong><?= h($counts[$key]) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <p class="report-note">Cotas em aberto <strong><?= h(money($data['pending'])) ?></strong></p>
        </section>
    </div>

    <div class="report-details">
        <section class="panel report-panel" aria-labelledby="history-title">
            <header class="report-heading">
                <div><p class="eyebrow">VALORES POR COMPETÊNCIA</p><h2 id="history-title">Histórico do caixa</h2></div>
            </header>
            <div class="report-table-scroll" role="region" aria-labelledby="history-title" tabindex="0">
                <table class="report-table">
                    <thead><tr><th scope="col">Mês</th><th scope="col">Arrecadado</th><th scope="col">Produtos</th><th scope="col">Despesas</th><th scope="col">Resultado</th><th scope="col">Saldo de caixa</th></tr></thead>
                    <tbody>
                        <?php foreach (array_reverse($series, true) as $period => $values): ?>
                            <tr<?= $period === $month ? ' class="selected"' : '' ?>>
                                <th scope="row"><a href="?month=<?= h($period) ?>"><?= h(month_label($period)) ?></a><small><?= $values['closed'] ? 'Fechado' : 'Em aberto' ?></small></th>
                                <td><?= h(money($values['collected'])) ?></td><td><?= h($values['contribution_units']) ?> un.</td><td><?= h(money($values['spent'])) ?></td>
                                <td class="<?= $values['net'] < 0 ? 'negative' : '' ?>"><?= h(money($values['net'])) ?></td>
                                <td class="<?= $values['balance'] < 0 ? 'negative' : '' ?>"><?= h(money($values['balance'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel report-panel" aria-labelledby="items-title">
            <header class="report-heading">
                <div><p class="eyebrow"><?= h(mb_strtoupper($label)) ?></p><h2 id="items-title">Maiores despesas</h2></div>
            </header>
            <?php if ($items): ?>
                <ul class="report-items">
                    <?php foreach ($items as $item): ?>
                        <?php $width = min(100, (int) round((int) $item['subtotal'] / max(1, $data['spent']) * 100)); ?>
                        <li>
                            <div><span><?= h($item['description']) ?></span><strong><?= h(money((int) $item['subtotal'])) ?></strong></div>
                            <svg viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect width="<?= h($width) ?>" height="6"/></svg>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted">Nenhuma compra registrada nesta competência.</p>
            <?php endif; ?>
            <a class="text-link report-detail-link" href="despesas.php?month=<?= h($month) ?>">Abrir despesas <?= icon('arrow', 15) ?></a>
        </section>
    </div>
</main>
<?php page_end(); ?>
