<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';

if (!$local || !in_array($config['db_host'], ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "A demonstração está disponível apenas em um banco local.\n");
    exit(1);
}

$month = current_month();
$firstMonth = shift_month($month, -5);
$members = [
    ['Ana Ribeiro', [57, 98, 106], [221, 169, 134], [53, 32, 32]],
    ['Bruno Lima', [52, 87, 128], [177, 116, 88], [39, 31, 38]],
    ['Camila Duarte', [123, 75, 111], [225, 166, 123], [74, 47, 38]],
    ['Diego Martins', [74, 104, 67], [203, 142, 103], [43, 31, 32]],
    ['Elisa Rocha', [112, 75, 143], [204, 145, 108], [48, 31, 51]],
    ['Felipe Nunes', [122, 87, 58], [224, 172, 138], [57, 41, 35]],
    ['Gabriela Reis', [36, 92, 109], [165, 107, 81], [39, 33, 41]],
    ['Henrique Alves', [105, 73, 81], [215, 159, 121], [66, 42, 32]],
    ['Isabela Melo', [74, 82, 128], [228, 177, 141], [52, 36, 38]],
];
$products = [
    ['Café em pó (500 g)', [2290, 2390, 2490, 2590, 2790, 2890], [4, 5, 5, 4, 4, 4]],
    ['Água mineral (fardo)', [1590, 1590, 1690, 1690, 1790, 1790], [3, 4, 4, 3, 4, 3]],
    ['Copos descartáveis (pacote)', [1190, 1190, 1250, 1250, 1340, 1340], [2, 2, 2, 2, 2, 2]],
    ['Filtro de papel (caixa)', [690, 690, 750, 750, 790, 790], [2, 2, 2, 2, 2, 2]],
    ['Açúcar (1 kg)', [529, 529, 575, 575, 629, 649], [2, 3, 2, 2, 2, 2]],
];
$patterns = ['PPPPPPPED', 'PPPPPDDEE', 'PPPPPPPPI', 'PPPPPPEID', 'PPPPPPPEI', 'PPPPDDDEI'];
$statuses = ['P' => 'pago', 'E' => 'em_dia', 'D' => 'devendo', 'I' => 'isento'];

try {
    finance_write(static function (?string $last) use ($firstMonth, $members, $products, $patterns, $statuses): void {
        $tables = ['people', 'expenses', 'monthly_status', 'monthly_contribution_items', 'quota_rates', 'monthly_quotas', 'monthly_due_dates', 'month_closures', 'expense_consolidations'];
        foreach ($tables as $table) {
            if (query("SELECT 1 FROM `{$table}` LIMIT 1")->fetchColumn()) {
                throw new DomainException('O banco já contém dados. A demonstração só pode ser criada em um banco vazio.');
            }
        }
        $people = [];
        foreach ($members as [$name, $background, $skin, $hair]) {
            $portrait = imagecreatetruecolor(320, 320);
            $outline = imagecolorallocate($portrait, ...$hair);
            $face = imagecolorallocate($portrait, ...$skin);
            imagefill($portrait, 0, 0, imagecolorallocate($portrait, ...$background));
            imagefilledellipse($portrait, 160, 338, 225, 170, $outline);
            imagefilledellipse($portrait, 160, 130, 148, 189, $outline);
            imagefilledellipse($portrait, 160, 158, 130, 142, $face);
            imagefilledellipse($portrait, 137, 145, 10, 7, $outline);
            imagefilledellipse($portrait, 183, 145, 10, 7, $outline);
            imagesetthickness($portrait, 3);
            imagearc($portrait, 160, 177, 32, 15, 6, 174, $outline);
            ob_start();
            $encoded = imagewebp($portrait);
            $bytes = ob_get_clean();
            if (!$encoded || $bytes === '') {
                throw new RuntimeException('Falha ao preparar um retrato fictício.');
            }
            query('INSERT INTO people (name, joined_month, photo, photo_key) VALUES (?, ?, ?, ?)', [
                $name, $firstMonth . '-01', $bytes, bin2hex(random_bytes(16)),
            ]);
            $people[] = (int) db()->lastInsertId();
        }
        $series = array_map(static fn(): string => bin2hex(random_bytes(16)), $products);
        foreach ($patterns as $index => $pattern) {
            $period = shift_month($firstMonth, $index);
            $date = $period . '-01';
            if ($index === 0 || $index === 4) {
                save_quota($date, $index === 0 ? 3500 : 4000);
            }
            foreach ($products as $item => [$description, $prices, $quantities]) {
                query('INSERT INTO expenses (month, series_key, description, cents, quantity, recurring) VALUES (?, ?, ?, ?, ?, 1)', [
                    $date, $series[$item], $description, $prices[$index], $quantities[$index],
                ]);
            }
            if ($index === 2) {
                query('INSERT INTO expenses (month, series_key, description, cents, quantity, recurring) VALUES (?, ?, ?, 2490, 1, 0)', [
                    $date, bin2hex(random_bytes(16)), 'Reposição de jarra térmica',
                ]);
            }
            foreach ($people as $position => $person) {
                record_payment_status($period, $person, $statuses[$pattern[$position]]);
            }
            if ($index < count($patterns) - 1) {
                query('INSERT INTO expense_consolidations (month, total_cents) VALUES (?, ?)', [$date, expense_total($date)]);
                close_month($period, $last);
                $last = $date;
            }
        }
    });
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}

echo 'Demonstração criada de ' . month_label($firstMonth) . ' a ' . month_label($month) . ', com 9 participantes fictícios e 5 fechamentos.' . PHP_EOL;
