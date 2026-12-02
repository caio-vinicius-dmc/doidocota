<?php

declare(strict_types=1);

function icon(string $name, int $size = 20): string
{
    $paths = [
        'mark' => '<path d="M3 9h18M3 15h18M10 3 7 21M17 3l-3 18"/>',
        'expand' => '<path d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3m0 8v3a2 2 0 0 1-2 2h-3m-8 0H5a2 2 0 0 1-2-2v-3"/>',
        'shrink' => '<path d="M8 3v3a2 2 0 0 1-2 2H3m13-5v3a2 2 0 0 0 2 2h3m0 8h-3a2 2 0 0 0-2 2v3m-8 0v-3a2 2 0 0 0-2-2H3"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/>',
        'arrow' => '<path d="M4 12h15m-6-6 6 6-6 6"/>',
        'left' => '<path d="m15 18-6-6 6-6"/>',
        'right' => '<path d="m9 18 6-6-6-6"/>',
        'down' => '<path d="m6 9 6 6 6-6"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'people' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/><circle cx="9" cy="7" r="4"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'alert' => '<path d="M10.3 4a2 2 0 0 1 3.4 0l8 14a2 2 0 0 1-1.7 3H4a2 2 0 0 1-1.7-3zM12 9v4m0 4h.01"/>',
        'spark' => '<path d="M12 2l2.5 7.5L22 12l-7.5 2.5L12 22l-2.5-7.5L2 12l7.5-2.5z"/>',
        'wallet' => '<path d="M20 8V6a2 2 0 0 0-2-2H6a3 3 0 0 0 0 6h14a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H6a3 3 0 0 1-3-3V7m19 6h-5a2 2 0 0 0 0 4h5"/>',
        'receipt' => '<path d="M5 3l3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2-3 2zm4 6h6m-6 5h6"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'chart' => '<path d="M3 3v17h18M8 15v-3m5 3V8m5 7V5"/>',
        'gift' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13"/><path d="M12 8H8a3 3 0 1 1 3-3zm0 0h4a3 3 0 1 0-3-3z"/>',
        'exit' => '<path d="M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5m5-15 6 6-6 6m6-6H9"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="m16 16 4 4"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 4H6a2 2 0 0 0-2 2v10"/>',
        'pause' => '<path d="M9 5v14m6-14v14"/>',
        'play' => '<path d="m8 5 12 7-12 7z"/>',
    ];
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function page_start(string $title, string $class): void
{
    ?>
    <!doctype html>
    <html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#101112">
        <title><?= h($title) ?> · DoidoCota</title>
        <link rel="stylesheet" href="assets/main.css?v=<?= h((int) filemtime(__DIR__ . '/../assets/main.css')) ?>">
        <link rel="icon" href="assets/mark.svg" type="image/svg+xml">
        <script src="assets/main.js?v=<?= h((int) filemtime(__DIR__ . '/../assets/main.js')) ?>" defer></script>
    </head>
    <body class="<?= h($class) ?>">
    <a class="skip-link" href="#main">Ir para o conteúdo</a>
    <?php
}

function brand(string $detail): void
{
    ?>
    <a class="brand" href="index.php"><span class="brand-mark"><?= icon('mark', 24) ?></span>
        <span class="brand-copy"><strong>doido<span>cota</span></strong><small><?= h($detail) ?></small></span>
    </a>
    <?php
}

function page_end(): void
{
    echo '</body></html>';
}

function avatar(array $person, string $size = ''): void
{
    $letters = preg_split('/\s+/u', trim($person['name']), -1, PREG_SPLIT_NO_EMPTY);
    $initials = mb_substr($letters[0] ?? '?', 0, 1);
    if (count($letters) > 1) {
        $initials .= mb_substr($letters[count($letters) - 1], 0, 1);
    }
    ?>
    <span class="avatar <?= h($size) ?> tint-<?= (int) $person['id'] % 5 ?>" aria-hidden="true">
        <span><?= h(mb_strtoupper($initials)) ?></span>
        <?php if ($person['photo_key']): ?>
            <img src="photo.php?id=<?= h($person['id']) ?>&amp;v=<?= h($person['photo_key']) ?>" alt="" decoding="async">
        <?php endif; ?>
    </span>
    <?php
}

function badge(string $status): void
{
    $icons = ['pago' => 'check', 'em_dia' => 'clock', 'devendo' => 'alert', 'isento' => 'spark', 'contribuiu' => 'gift'];
    ?>
    <span class="badge <?= h($status) ?>"><?= icon($icons[$status], 15) ?><?= h(STATUSES[$status]) ?></span>
    <?php
}

function csrf_field(): void
{
    ?><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><?php
}

function admin_header(string $page, string $month): void
{
    $links = [
        'controle.php' => ['grid', 'Controle'],
        'indicadores.php' => ['chart', 'Indicadores'],
        'pessoas.php' => ['people', 'Pessoas'],
        'despesas.php' => ['receipt', 'Despesas'],
        'acesso.php' => ['lock', 'Acesso'],
    ];
    ?>
    <header class="topbar admin-top"><div class="shell topbar-inner">
        <?php brand('ÁREA ADMINISTRATIVA'); ?>
        <nav class="admin-nav" aria-label="Administração">
            <?php foreach ($links as $url => [$symbol, $name]): ?>
                <a href="<?= h($url) ?>?month=<?= h($month) ?>" <?= $url === $page ? 'aria-current="page"' : '' ?>>
                    <?= icon($symbol, 17) ?><?= h($name) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="top-actions">
            <a class="button quiet mural-link" href="index.php" aria-label="Abrir mural público"><?= icon('expand', 17) ?><span>Mural</span></a>
            <form method="post" action="sair.php"><?php csrf_field(); ?><button class="button quiet icon-button" aria-label="Sair da administração" title="Sair"><?= icon('exit', 19) ?></button></form>
        </div>
    </div></header>
    <?php
}

function month_picker(string $month): void
{
    $previous = shift_month($month, -1);
    $next = shift_month($month, 1);
    ?>
    <div class="period-control">
        <?php if (valid_month($previous)): ?><a class="button icon-button" aria-label="Mês anterior" href="?month=<?= h($previous) ?>"><?= icon('left', 18) ?></a><?php endif; ?>
        <form class="period-form" method="get">
            <label for="month"><?= icon('calendar', 18) ?><span>Competência</span></label>
            <input type="month" id="month" name="month" aria-label="Competência" value="<?= h($month) ?>" min="2000-01" max="2099-12" required>
            <button class="button compact" type="submit" aria-label="Abrir mês selecionado"><?= icon('arrow', 16) ?></button>
        </form>
        <?php if (valid_month($next)): ?><a class="button icon-button" aria-label="Próximo mês" href="?month=<?= h($next) ?>"><?= icon('right', 18) ?></a><?php endif; ?>
    </div>
    <?php
}

function notice(?array $message): void
{
    if ($message) {
        ?><div class="notice <?= h($message['type']) ?>" role="<?= $message['type'] === 'error' ? 'alert' : 'status' ?>"><?= h($message['message']) ?></div><?php
    }
}

function metrics(array $ledger): array
{
    $values = [];
    foreach (['collected', 'spent', 'net', 'opening', 'balance', 'pending'] as $key) {
        $values[$key] = money($ledger[$key]);
    }
    $values['contribution_units'] = $ledger['contribution_units'] . ($ledger['contribution_units'] === 1 ? ' unidade entregue' : ' unidades entregues');
    $values['contribution_people'] = $ledger['contribution_people'] . ($ledger['contribution_people'] === 1 ? ' contribuição' : ' contribuições');
    return $values;
}
