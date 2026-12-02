<?php

declare(strict_types=1);

function uploaded_photo(?array $file): ?string
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('Envie uma foto de até 5 MB.');
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
        || $info[0] < 1 || $info[1] < 1 || $info[0] > 6000 || $info[1] > 6000 || $info[0] * $info[1] > 16000000) {
        throw new DomainException('Escolha uma imagem JPG, PNG ou WebP de até 16 megapixels.');
    }
    $original = @imagecreatefromstring(file_get_contents($file['tmp_name']));
    if (!$original) {
        throw new DomainException('Não foi possível ler esta imagem.');
    }
    $side = min($info[0], $info[1]);
    $size = min($side, 512);
    $photo = imagecreatetruecolor($size, $size);
    imagealphablending($photo, false);
    imagesavealpha($photo, true);
    imagecopyresampled($photo, $original, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), $size, $size, $side, $side);
    ob_start();
    $encoded = imagewebp($photo, null, 85);
    $bytes = ob_get_clean();
    if (!$encoded || $bytes === '') {
        throw new DomainException('Não foi possível processar esta foto.');
    }
    return $bytes;
}
