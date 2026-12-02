<?php

declare(strict_types=1);

const STATUSES = ['pago' => 'Pago', 'em_dia' => 'Em dia', 'devendo' => 'Devendo', 'isento' => 'Isento', 'contribuiu' => 'Contribuiu'];
const MONTH_NAMES = [
    1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
    'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
];

function valid_month(string $value): bool
{
    return preg_match('/\A20[0-9]{2}-(0[1-9]|1[0-2])\z/', $value) === 1;
}

function current_month(): string
{
    return date('Y-m');
}

function month_from(array $source): string
{
    $value = input($source, 'month');
    return valid_month($value) ? $value : current_month();
}

function shift_month(string $month, int $step): string
{
    return (new DateTimeImmutable($month . '-01'))->modify(sprintf('%+d month', $step))->format('Y-m');
}

function month_label(string $month): string
{
    return MONTH_NAMES[(int) substr($month, 5, 2)] . ' de ' . substr($month, 0, 4);
}

function money(int $cents): string
{
    $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string) abs(intdiv($cents, 100)));
    return sprintf('%sR$ %s,%02d', $cents < 0 ? '−' : '', $whole, abs($cents % 100));
}

function cents_from(string $value): int
{
    if (!preg_match('/\A([0-9]{1,7})(?:[,.]([0-9]{1,2}))?\z/', $value, $parts)) {
        throw new DomainException('Informe um valor como 120 ou 120,50.');
    }
    $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    if ($cents < 1) {
        throw new DomainException('O valor deve ser maior que zero.');
    }
    return $cents;
}

function required_text(string $value, int $max, string $label): string
{
    if (!mb_check_encoding($value, 'UTF-8') || $value === '' || mb_strlen($value, 'UTF-8') > $max) {
        throw new DomainException(sprintf('Informe %s com até %d caracteres.', $label, $max));
    }
    return $value;
}

function id_from(string $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
    if ($id === false) {
        throw new DomainException('Registro inválido.');
    }
    return $id;
}

function due_dates_available(): bool
{
    static $available;
    if ($available !== null) {
        return $available;
    }
    try {
        query('SELECT due_date FROM monthly_due_dates LIMIT 0');
        $available = true;
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1146) {
            throw $error;
        }
        $available = false;
    }
    return $available;
}

function month_due_date(string $month): ?string
{
    if (!due_dates_available()) {
        return null;
    }
    return query('SELECT due_date FROM monthly_due_dates WHERE month = ?', [$month . '-01'])->fetchColumn() ?: null;
}

function pending_status(string $status, ?string $dueDate, string $today): string
{
    if ($dueDate === null || !in_array($status, ['em_dia', 'devendo'], true)) {
        return $status;
    }
    return $today > $dueDate ? 'devendo' : 'em_dia';
}

function participants(string $month, ?bool $closed = null): array
{
    $date = $month . '-01';
    $closed ??= (bool) query('SELECT 1 FROM month_closures WHERE month = ?', [$date])->fetchColumn();
    if ($closed) {
        return query(
            'SELECT p.id, p.name, p.photo_key, c.status, 1 AS registered, c.share_cents AS share,
                    (p.archived_month IS NOT NULL AND p.archived_month <= ?) AS inactive
               FROM closed_month_people c JOIN people p ON p.id = c.person_id
              WHERE c.month = ? ORDER BY p.id',
            [$date, $date]
        )->fetchAll(PDO::FETCH_ASSOC);
    }
    $people = query(
        "SELECT p.id, p.name, p.photo_key, COALESCE(s.status, 'em_dia') AS status,
                s.status IS NOT NULL AS registered,
                (p.archived_month IS NOT NULL AND p.archived_month <= ?) AS inactive
           FROM people p
           LEFT JOIN monthly_status s ON s.person_id = p.id AND s.month = ?
          WHERE p.joined_month <= ? AND (
                p.archived_month IS NULL OR p.archived_month > ? OR s.status IN ('pago', 'contribuiu')
          )
          ORDER BY p.id",
        [$date, $date, $date, $date]
    )->fetchAll(PDO::FETCH_ASSOC);
    $dueDate = month_due_date($month);
    $today = date('Y-m-d');
    foreach ($people as &$person) {
        $person['status'] = pending_status($person['status'], $dueDate, $today);
    }
    unset($person);
    return $people;
}

function visible_participants(array $people): array
{
    return array_values(array_filter($people, static fn(array $person): bool => !(bool) $person['inactive']));
}

function participant_counts(array $people): array
{
    $counts = array_fill_keys(array_keys(STATUSES), 0);
    foreach ($people as $person) {
        $counts[$person['status']]++;
    }
    return $counts;
}

function update_status(string $month, int $person, string $status): bool
{
    $date = $month . '-01';
    $statement = query(
        'INSERT INTO monthly_status (month, person_id, status)
         SELECT ?, id, ? FROM people
          WHERE id = ? AND joined_month <= ? AND (archived_month IS NULL OR archived_month > ?)
         ON DUPLICATE KEY UPDATE status = VALUES(status)',
        [$date, $status, $person, $date, $date]
    );
    // An unchanged status has zero affected rows too.
    return $statement->rowCount() > 0 || (bool) query(
        'SELECT id FROM people WHERE id = ? AND joined_month <= ? AND (archived_month IS NULL OR archived_month > ?)',
        [$person, $date, $date]
    )->fetchColumn();
}

function clone_expenses(string $month): int
{
    return query(
        'INSERT INTO expenses (month, series_key, description, cents, quantity, recurring)
         SELECT ?, series_key, description, cents, quantity, recurring FROM expenses
          WHERE month = ? AND recurring = 1 ORDER BY id
         ON DUPLICATE KEY UPDATE series_key = VALUES(series_key)',
        [$month . '-01', shift_month($month, -1) . '-01']
    )->rowCount();
}
