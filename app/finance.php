<?php

declare(strict_types=1);

function finance_write(callable $write): mixed
{
    $connection = db();
    $connection->beginTransaction();
    try {
        // Serialize cash and membership writes against closure and reopening.
        $last = query('SELECT last_closed_month FROM finance_state WHERE id = 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if (!$last) {
            throw new RuntimeException('Finance state is missing.');
        }
        $result = $write($last['last_closed_month']);
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        $connection->rollBack();
        throw $error;
    }
}

function last_closed_month(): ?string
{
    return query('SELECT last_closed_month FROM finance_state WHERE id = 1')->fetchColumn() ?: null;
}

function require_open_month(string $date, ?string $last): void
{
    if ($last !== null && $date <= $last) {
        throw new DomainException('Esta competência está bloqueada pelo fechamento.');
    }
}

function quantity_from(string $value): int
{
    if (!preg_match('/\A[0-9]{1,4}\z/', $value) || (int) $value < 1) {
        throw new DomainException('Informe uma quantidade inteira de 1 a 9.999.');
    }
    return (int) $value;
}

function expense_consolidation(string $date): ?int
{
    $total = query('SELECT total_cents FROM expense_consolidations WHERE month = ?', [$date])->fetchColumn();
    return $total === false ? null : (int) $total;
}

function expense_total(string $date): int
{
    return (int) query('SELECT COALESCE(SUM(cents * quantity), 0) FROM expenses WHERE month = ?', [$date])->fetchColumn();
}

function quota_for(string $date): array
{
    $snapshot = query('SELECT cents FROM monthly_quotas WHERE month = ?', [$date])->fetch(PDO::FETCH_ASSOC);
    if ($snapshot) {
        return [
            'quota' => $snapshot['cents'] === null ? null : (int) $snapshot['cents'],
            'legacy' => $snapshot['cents'] === null,
        ];
    }
    $rate = query('SELECT cents FROM quota_rates WHERE month <= ? ORDER BY month DESC LIMIT 1', [$date])->fetchColumn();
    return ['quota' => $rate === false ? null : (int) $rate, 'legacy' => false];
}

function save_quota(string $date, int $cents): void
{
    $fee = quota_for($date);
    $paid = query("SELECT 1 FROM monthly_status WHERE month = ? AND status IN ('pago', 'contribuiu') LIMIT 1", [$date])->fetchColumn();
    if ($paid && $fee['quota'] !== $cents) {
        throw new DomainException('Há cotas cumpridas neste mês. Use uma competência posterior para o novo valor.');
    }
    query(
        'INSERT INTO quota_rates (month, cents) VALUES (?, ?) ON DUPLICATE KEY UPDATE cents = VALUES(cents)',
        [$date, $cents]
    );
    query('UPDATE monthly_quotas SET cents = ? WHERE month = ?', [$cents, $date]);
}

function save_due_date(string $month, string $dueDate): void
{
    if (!due_dates_available()) {
        throw new DomainException('Importe o schema.sql atualizado no banco do site para habilitar os vencimentos mensais.');
    }
    $parsed = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $dueDate)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate)
        : false;
    if (!$parsed || $parsed->format('Y-m-d') !== $dueDate || substr($dueDate, 0, 7) !== $month) {
        throw new DomainException('Escolha uma data de vencimento dentro da competência selecionada.');
    }
    query(
        'INSERT INTO monthly_due_dates (month, due_date) VALUES (?, ?) ON DUPLICATE KEY UPDATE due_date = VALUES(due_date)',
        [$month . '-01', $dueDate]
    );
}

function record_payment_status(string $month, int $person, string $status): void
{
    if ($status === 'contribuiu' && (!contributions_available() || !query(
        'SELECT 1 FROM monthly_contribution_items WHERE month = ? AND person_id = ? LIMIT 1',
        [$month . '-01', $person]
    )->fetchColumn())) {
        throw new DomainException('No Controle mensal, clique em Produtos na linha da pessoa e cadastre os itens e as quantidades para confirmar a contribuição.');
    }
    if (in_array($status, ['pago', 'contribuiu'], true)) {
        $date = $month . '-01';
        $fee = quota_for($date);
        if ($fee['quota'] === null && !$fee['legacy']) {
            throw new DomainException('Defina o valor da cota antes de marcar um pagamento.');
        }
        if ($fee['quota'] !== null) {
            query('INSERT IGNORE INTO monthly_quotas (month, cents) VALUES (?, ?)', [$date, $fee['quota']]);
        }
    }
    if (!update_status($month, $person, $status)) {
        throw new DomainException('Esta pessoa não participa da competência selecionada.');
    }
    if ($status !== 'contribuiu' && contributions_available()) {
        query('DELETE FROM monthly_contribution_items WHERE month = ? AND person_id = ?', [$month . '-01', $person]);
    }
}

function contributions_available(): bool
{
    static $available;
    if ($available !== null) return $available;
    try {
        query('SELECT description, quantity FROM monthly_contribution_items LIMIT 0');
        $available = true;
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1146) throw $error;
        $available = false;
    }
    return $available;
}

function month_contributions(string $month): array
{
    if (!contributions_available()) {
        return [];
    }
    $deliveries = [];
    foreach (query(
        "SELECT i.person_id, i.description, i.quantity FROM monthly_contribution_items i
          JOIN monthly_status s ON s.month = i.month AND s.person_id = i.person_id
         WHERE i.month = ? AND s.status = 'contribuiu' ORDER BY i.id",
        [$month . '-01']
    )->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $deliveries[$item['person_id']][] = $item;
    }
    return $deliveries;
}

function save_product_contribution(string $month, int $person, array $items): void
{
    if (!contributions_available()) {
        throw new DomainException('Importe o schema.sql atualizado para habilitar as contribuições em produtos.');
    }
    if (!$items || count($items) > 20) {
        throw new DomainException('Informe entre 1 e 20 itens para a contribuição.');
    }
    $validItems = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            throw new DomainException('Confira os produtos e as quantidades informados.');
        }
        $validItems[] = [
            'description' => required_text(input($item, 'description'), 120, 'um produto'),
            'quantity' => quantity_from(input($item, 'quantity')),
        ];
    }
    if (!update_status($month, $person, 'em_dia')) {
        throw new DomainException('Esta pessoa não participa da competência selecionada.');
    }
    $date = $month . '-01';
    query('DELETE FROM monthly_contribution_items WHERE month = ? AND person_id = ?', [$date, $person]);
    foreach ($validItems as $item) {
        query('INSERT INTO monthly_contribution_items (month, person_id, description, quantity) VALUES (?, ?, ?, ?)', [
            $date, $person, $item['description'], $item['quantity'],
        ]);
    }
    record_payment_status($month, $person, 'contribuiu');
}

function ledger(string $month): array
{
    $date = $month . '-01';
    $closure = query('SELECT * FROM month_closures WHERE month = ?', [$date])->fetch(PDO::FETCH_ASSOC);
    $people = participants($month, (bool) $closure);
    $fee = $closure
        ? ['quota' => $closure['quota_cents'] === null ? null : (int) $closure['quota_cents'], 'legacy' => $closure['quota_cents'] === null]
        : quota_for($date);
    $consolidated = expense_consolidation($date);
    $spent = $closure ? (int) $closure['spent_cents'] : ($consolidated ?? expense_total($date));
    $opening = $closure
        ? (int) $closure['opening_cents']
        : (int) query('SELECT balance_cents FROM month_closures WHERE month < ? ORDER BY month DESC LIMIT 1', [$date])->fetchColumn();
    $headcount = count($people) - count(array_filter($people, static fn(array $person): bool => $person['status'] === 'isento'));
    $share = $fee['quota'] ?? ($fee['legacy'] && $headcount ? intdiv($spent, $headcount) : 0);
    $remainder = $fee['legacy'] && $headcount ? $spent % $headcount : 0;
    $collected = 0;
    $pending = 0;
    $counts = array_fill_keys(array_keys(STATUSES), 0);
    $eligible = 0;
    foreach ($people as &$person) {
        if ($closure) {
            $person['share'] = (int) $person['share'];
        } else {
            $person['share'] = $person['status'] === 'isento' ? 0 : $share + (int) ($eligible++ < $remainder);
        }
        if (in_array($person['status'], ['em_dia', 'devendo'], true)) {
            $pending += $person['share'];
        }
        $counts[$person['status']]++;
        if ($person['status'] === 'pago') {
            $collected += $person['share'];
        }
    }
    unset($person);
    if ($closure) {
        $collected = (int) $closure['collected_cents'];
    }
    $units = contributions_available() ? (int) query(
        "SELECT COALESCE(SUM(i.quantity), 0) FROM monthly_contribution_items i
          JOIN monthly_status s ON s.month = i.month AND s.person_id = i.person_id
         WHERE i.month = ? AND s.status = 'contribuiu'",
        [$date]
    )->fetchColumn() : 0;
    usort($people, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);
    return $fee + [
        'people' => $people,
        'spent' => $spent,
        'opening' => $opening,
        'collected' => $collected,
        'pending' => $pending,
        'contribution_units' => $units,
        'contribution_people' => $counts['contribuiu'],
        'net' => $collected - $spent,
        'balance' => $closure ? (int) $closure['balance_cents'] : $opening + $collected - $spent,
        'counts' => $counts,
        'closed' => (bool) $closure,
        'consolidated' => $consolidated !== null,
        'due_date' => month_due_date($month),
    ];
}

function earlier_open_month(string $date, ?string $last): ?string
{
    $lower = $last ?? '1999-12-01';
    $earlier = query(
        'SELECT MIN(month) FROM (
            SELECT MIN(month) AS month FROM expenses WHERE month > ? AND month < ?
            UNION ALL
            SELECT MIN(month) AS month FROM monthly_status WHERE month > ? AND month < ?
            UNION ALL
            SELECT MIN(month) AS month FROM expense_consolidations WHERE month > ? AND month < ?
         ) AS movements',
        [$lower, $date, $lower, $date, $lower, $date]
    )->fetchColumn();
    return $earlier ? substr($earlier, 0, 7) : null;
}

function close_month(string $month, ?string $last): void
{
    $date = $month . '-01';
    if ($month > current_month()) {
        throw new DomainException('O fechamento está disponível até a competência atual.');
    }
    $earlier = earlier_open_month($date, $last);
    if ($earlier !== null) {
        throw new DomainException('Feche primeiro ' . mb_strtolower(month_label($earlier)) . ', que ainda tem lançamentos.');
    }
    $data = ledger($month);
    if ($data['quota'] === null && !$data['legacy']) {
        throw new DomainException('Defina o valor da cota antes de fechar o mês.');
    }
    if (!$data['consolidated']) {
        throw new DomainException('Consolide as despesas da competência antes de fechar o mês.');
    }
    query(
        'INSERT INTO month_closures (month, opening_cents, collected_cents, spent_cents, balance_cents, quota_cents)
         VALUES (?, ?, ?, ?, ?, ?)',
        [$date, $data['opening'], $data['collected'], $data['spent'], $data['balance'], $data['quota']]
    );
    foreach ($data['people'] as $person) {
        query('INSERT INTO closed_month_people (month, person_id, status, share_cents) VALUES (?, ?, ?, ?)', [
            $date, $person['id'], $person['status'], $person['share'],
        ]);
    }
    query('UPDATE finance_state SET last_closed_month = ? WHERE id = 1', [$date]);
}

function reopen_month(string $date, ?string $last): void
{
    if ($date !== $last) {
        throw new DomainException('Reabra primeiro o fechamento mais recente.');
    }
    query('DELETE FROM month_closures WHERE month = ?', [$date]);
    query('UPDATE finance_state SET last_closed_month = (SELECT MAX(month) FROM month_closures) WHERE id = 1');
}
