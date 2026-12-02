<?php

declare(strict_types=1);

define('PUBLIC_PAGE', true);
require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/ui.php';
require __DIR__ . '/app/wall.php';

$wallHash = wall_password_hash();
if ($wallHash !== null) {
    header('X-Robots-Tag: noindex, nofollow');
    start_session();
    if (!wall_access_allowed($wallHash)) {
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                if (!csrf_valid(input($_POST, 'csrf'))) {
                    throw new DomainException('A página expirou. Tente novamente.');
                }
                unlock_wall($wallHash, is_string($_POST['password'] ?? null) ? $_POST['password'] : '');
                redirect('index.php');
            } catch (DomainException $exception) {
                http_response_code(422);
                $error = ['type' => 'error', 'message' => $exception->getMessage()];
            }
        }
        page_start('Mural protegido', 'public-wall login');
        ?>
        <header class="topbar"><div class="shell topbar-inner"><?php brand('MURAL DO GRUPO'); ?></div></header>
        <main id="main" class="shell login-main" data-wall-locked>
            <section class="panel login-card">
                <span class="metric-icon accent"><?= icon('lock', 23) ?></span>
                <p class="eyebrow">MURAL DO GRUPO</p>
                <h1>Mural protegido</h1>
                <p class="muted">Digite a senha compartilhada pelo grupo para ver o mural.</p>
                <?php notice($error); ?>
                <form method="post" class="stack-form">
                    <?php csrf_field(); ?>
                    <label>Senha do mural<input name="password" type="password" autocomplete="current-password" maxlength="72" required></label>
                    <button class="button primary" type="submit">Abrir mural<?= icon('arrow', 18) ?></button>
                </form>
            </section>
        </main>
        <?php
        page_end();
        exit;
    }
    session_write_close();
}

$month = current_month();
$ledger = ledger($month);
$people = visible_participants($ledger['people']);
$deliveries = month_contributions($month);
$cash = [
    'collected' => ['wallet', 'pago', 'Arrecadado', $ledger['collected']],
    'spent' => ['receipt', 'accent', 'Despesas', $ledger['spent']],
    'surplus' => ['spark', 'pago', 'Sobrou', max(0, $ledger['net'])],
    'shortfall' => ['alert', 'em_dia', 'Falta para cobrir', max(0, -$ledger['net'])],
    'total' => ['wallet', $ledger['opening'] + $ledger['collected'] < 0 ? 'devendo' : 'accent', 'Total com saldo anterior', $ledger['opening'] + $ledger['collected']],
];
if ($ledger['contribution_units'] > 0) {
    $cash['products'] = ['gift', 'contribuiu', 'Produtos entregues', $ledger['contribution_units']];
}
$groups = array_fill_keys(array_keys(STATUSES), []);
foreach ($people as $person) {
    unset($person['registered'], $person['share']);
    $groups[$person['status']][] = $person;
}
$revision = hash('sha256', serialize([$month, $groups, $cash, $deliveries, $ledger['opening'], $ledger['due_date']]));
$pendingPeople = array_merge($groups['devendo'], $groups['em_dia']);
$count = count($pendingPeople);
$activeStatus = $count ? $pendingPeople[0]['status'] : 'pago';
$dueLabel = $ledger['due_date'] !== null ? (new DateTimeImmutable($ledger['due_date']))->format('d/m') : null;
$spotlightInfo = [
    'em_dia' => [
        'title' => 'Lembrete da cota',
        'message' => $dueLabel ? 'Seu pagamento está sendo aguardado até ' . $dueLabel . '.' : 'Sua cota está em dia. Lembre-se de confirmar o pagamento.',
        'card' => $dueLabel ? 'Pagamento esperado até ' . $dueLabel : 'Pagamento aguardado',
    ],
    'devendo' => [
        'title' => 'Cotas em atraso',
        'message' => $dueLabel ? 'O vencimento foi em ' . $dueLabel . '. Regularize sua cota.' : 'Um lembrete para regularizar a cota com o grupo.',
        'card' => $dueLabel ? 'Cota vencida em ' . $dueLabel : 'Cota a regularizar',
    ],
];
$total = count($people);
$groupInfo = [
    'pago' => ['check', 'Cota quitada'],
    'em_dia' => ['clock', 'Pagamento a confirmar'],
    'devendo' => ['alert', 'Cota em atraso'],
    'isento' => ['spark', 'Sem cobrança no mês'],
    'contribuiu' => ['gift', 'Cota cumprida em produtos'],
];
$visibleStatuses = STATUSES;
foreach (['isento', 'contribuiu'] as $optionalStatus) {
    if (!$groups[$optionalStatus]) unset($visibleStatuses[$optionalStatus]);
}
page_start('Mural de Cotas', 'public-wall');
?>
<header class="topbar wall-topbar"><div class="shell topbar-inner">
    <?php brand('MURAL DO GRUPO'); ?>
    <div class="top-actions">
        <button class="button quiet fullscreen" type="button" data-fullscreen hidden>
            <span data-enter><?= icon('expand', 17) ?><span>Tela cheia</span></span>
            <span data-exit hidden><?= icon('shrink', 17) ?><span>Sair da tela cheia</span></span>
        </button>
    </div>
</div></header>
<main id="main" class="shell wall-main" data-wall data-revision="<?= h($revision) ?>">
    <div class="wall-heading">
        <h1 id="wall-title">Mural de <em>Cotas.</em></h1>
        <span class="wall-period"><?= icon('calendar', 15) ?><time datetime="<?= h($month) ?>"><?= h(month_label($month)) ?></time></span>
    </div>
    <section class="spotlight <?= $count ? 'has-pending' : 'all-clear' ?>" data-tone="<?= h($activeStatus) ?>" aria-labelledby="spotlight-title" <?= $count > 1 ? 'data-carousel' : '' ?>>
        <div class="spotlight-copy">
            <div class="spotlight-heading">
                <span class="spotlight-kicker">
                    <span data-alert-symbol <?= $activeStatus !== 'devendo' ? 'hidden' : '' ?>><?= icon('alert', 16) ?></span>
                    <span data-reminder-symbol <?= $activeStatus !== 'em_dia' ? 'hidden' : '' ?>><?= icon('clock', 16) ?></span>
                    <?php if (!$count): ?><?= icon('spark', 16) ?><?php endif; ?>
                    DESTAQUE DO MÊS
                </span>
                <h2 id="spotlight-title" data-spotlight-title><?= $count ? h($spotlightInfo[$activeStatus]['title']) : 'Sem cotas em atraso' ?></h2>
                <p data-spotlight-description><?= $count ? h($spotlightInfo[$activeStatus]['message']) : ($total ? 'O grupo segue sem pendências.' : 'O destaque aparece quando houver cotas aguardando pagamento.') ?></p>
            </div>
            <?php if ($count > 1): ?>
                <div class="carousel-actions">
                    <button class="button icon-button" type="button" data-prev aria-label="Participante anterior"><?= icon('left', 17) ?></button>
                    <span class="carousel-count" data-position aria-live="off">01 / <?= h(str_pad((string) $count, 2, '0', STR_PAD_LEFT)) ?></span>
                    <button class="button icon-button" type="button" data-next aria-label="Próximo participante"><?= icon('right', 17) ?></button>
                    <button class="button icon-button" type="button" data-pause aria-label="Pausar carrossel">
                        <span data-pause-icon><?= icon('pause', 17) ?></span>
                        <span data-play-icon hidden><?= icon('play', 17) ?><span class="carousel-play-text">Reproduzir</span></span>
                    </button>
                </div>
                <div class="sr-only" role="status" data-slide-message></div>
            <?php endif; ?>
        </div>
        <div class="spotlight-frame">
            <div class="spotlight-stage" aria-live="off">
                <?php foreach ($pendingPeople as $index => $person): ?>
                    <div class="slide" data-slide data-status="<?= h($person['status']) ?>"
                        data-title="<?= h($spotlightInfo[$person['status']]['title']) ?>" data-message="<?= h($spotlightInfo[$person['status']]['message']) ?>"
                        data-depth="<?= $index === 0 ? 'front' : 'back' ?>" <?= $index > 0 ? 'hidden' : '' ?>>
                        <span class="portrait-ring"><?php avatar($person, 'portrait'); ?></span>
                        <div class="slide-copy"><?php badge($person['status']); ?><strong><?= h($person['name']) ?></strong><span><?= h($spotlightInfo[$person['status']]['card']) ?></span></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$count): ?>
                    <div class="slide empty-slide">
                        <span class="portrait-ring"><span class="clear-art"><?= icon('check', 52) ?></span></span>
                        <div class="slide-copy"><strong><?= $total ? 'Mural tranquilo' : 'Tudo pronto para começar' ?></strong><span><?= $total ? 'O grupo segue sem atrasos.' : 'A lista do grupo aparecerá aqui.' ?></span></div>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($count > 1): ?>
                <div class="carousel-speed" role="group" aria-label="Intervalo de troca das fotos" data-speed-controls hidden>
                    <span>Velocidade</span>
                    <?php foreach ([1, 2, 3] as $seconds): ?>
                        <button class="button" type="button" data-carousel-speed="<?= $seconds * 1000 ?>" aria-pressed="<?= $seconds === 2 ? 'true' : 'false' ?>" aria-label="Trocar de pessoa a cada <?= $seconds ?> <?= $seconds === 1 ? 'segundo' : 'segundos' ?>"><?= $seconds ?>s</button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <section class="wall-cash<?= $ledger['contribution_units'] > 0 ? ' has-contributions' : '' ?>" aria-labelledby="wall-cash-title">
        <h2 class="sr-only" id="wall-cash-title">Totais da competência atual</h2>
        <?php foreach ($cash as $key => [$symbol, $tone, $label, $value]): ?>
            <article class="panel wall-cash-card <?= h($tone) ?><?= $key === 'total' ? ' wall-cash-total' : '' ?>"<?= in_array($key, ['surplus', 'shortfall'], true) ? ' title="Considera apenas arrecadação e despesas desta competência."' : '' ?>>
                <span class="wall-cash-icon"><?= icon($symbol, 17) ?></span>
                <div><h3><?= h($label) ?></h3><strong data-wall-cash="<?= h($key) ?>"><?= $key === 'products' ? h($value . ' un.') : h(money($value)) ?></strong>
                    <?php if ($key === 'total'): ?>
                        <small>Saldo mês anterior: <span data-wall-opening><?= h(money($ledger['opening'])) ?></span></small>
                        <span class="sr-only">Arrecadado nesta competência mais saldo trazido do fechamento anterior, antes das despesas desta competência.</span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
    <details class="roster" id="participantes" data-wall-roster>
        <summary class="roster-summary">
            <span><?= icon('people', 17) ?><strong id="roster-title">Situação do grupo</strong></span>
            <span class="roster-meta">
                <span class="roster-count"><?= h($total) ?> <?= $total === 1 ? 'participante' : 'participantes' ?></span>
                <small data-roster-hint hidden>Role para ver mais</small>
                <?= icon('down', 16) ?>
            </span>
        </summary>
        <div class="roster-scroll" role="region" aria-labelledby="roster-title" tabindex="0" data-roster-scroll>
            <div class="status-grid<?= $groups['isento'] ? ' has-exempt' : '' ?><?= $groups['contribuiu'] ? ' has-contributions' : '' ?>">
                <?php foreach ($visibleStatuses as $key => $label): ?>
                    <section class="panel status-group <?= h($key) ?>">
                        <header class="status-heading">
                            <span class="metric-icon <?= h($key) ?>"><?= icon($groupInfo[$key][0], 20) ?></span>
                            <div><h3><?= h($label) ?></h3><span><?= h($groupInfo[$key][1]) ?></span></div>
                            <span class="group-count"><?= h(count($groups[$key])) ?></span>
                        </header>
                        <?php if ($groups[$key]): ?>
                            <ul class="wall-people">
                                <?php foreach ($groups[$key] as $person): ?>
                                    <?php if ($key === 'contribuiu'): ?>
                                        <li class="wall-contribution-person">
                                            <details class="wall-contribution" data-contribution-details="<?= h($person['id']) ?>">
                                                <summary class="wall-contribution-summary" aria-label="Produtos entregues por <?= h($person['name']) ?>">
                                                    <?php avatar($person); ?>
                                                    <span class="wall-contribution-name"><span><?= h($person['name']) ?></span><small>Ver produtos</small></span>
                                                    <?= icon('down', 15) ?>
                                                </summary>
                                                <?php if (!empty($deliveries[$person['id']])): ?>
                                                    <dl class="wall-contribution-items">
                                                        <?php foreach ($deliveries[$person['id']] as $item): ?>
                                                            <div><dt><?= h($item['description']) ?></dt><dd><?= h($item['quantity']) ?> un.</dd></div>
                                                        <?php endforeach; ?>
                                                    </dl>
                                                <?php else: ?>
                                                    <p class="wall-contribution-empty">Nenhum item informado.</p>
                                                <?php endif; ?>
                                            </details>
                                        </li>
                                    <?php else: ?>
                                        <li><?php avatar($person); ?><span><?= h($person['name']) ?></span></li>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="empty-state">Sem participantes.</p>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    </details>
</main>
<footer class="shell wall-footer"><span>DOIDOCOTA <i></i> MURAL DO GRUPO</span><span>Atualização automática a cada 60 segundos</span></footer>
<div class="toast error wall-message" role="status" data-wall-message></div>
<?php page_end(); ?>
