<?php

declare(strict_types=1);

define('PUBLIC_PAGE', true);
require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/wall.php';

$id = filter_var(input($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
$key = input($_GET, 'v');
if ($id && preg_match('/\A[a-f0-9]{32}\z/', $key)) {
    $person = query('SELECT photo, joined_month, archived_month FROM people WHERE id = ? AND photo_key = ?', [$id, $key])->fetch(PDO::FETCH_ASSOC);
    $date = current_month() . '-01';
    $hash = wall_password_hash();
    $publicPhoto = $person && $person['joined_month'] <= $date && (!$person['archived_month'] || $person['archived_month'] > $date);
    if ($person && ($hash !== null || !$publicPhoto)) {
        start_session();
        if (!isset($_SESSION['admin_id']) && !($publicPhoto && $hash !== null && wall_access_allowed($hash))) {
            $person = false;
        }
        session_write_close();
    }
    $photo = $person['photo'] ?? null;
    if (is_string($photo)) {
        header('Content-Type: image/webp');
        header('Content-Length: ' . strlen($photo));
        header('Cross-Origin-Resource-Policy: same-origin');
        echo $photo;
        exit;
    }
}
http_response_code(404);
