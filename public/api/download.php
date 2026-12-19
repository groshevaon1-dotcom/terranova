<?php
// Скачивание купленного материала по личной ссылке из письма.
// Ссылка живет 7 дней и дает до 5 скачиваний (значения в config.php).
// Файлы лежат вне веб-корня, в папке guides_dir.
declare(strict_types=1);
require __DIR__ . '/_guides.php';

function download_page(int $code, string $title, string $text): void
{
    $c = tn_config();
    $contact = (string)($c['guides_contact_email'] ?? 'info@terranov.ru');
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . tn_h($title) . ' — Terra Nova</title><meta name="robots" content="noindex, nofollow">'
        . '<link rel="stylesheet" href="/assets/css/style.css?v=20261219b"></head><body>'
        . '<header class="header"><div class="header__in"><a class="logo" href="/" aria-label="Terra Nova, на главную">'
        . '<span class="logo__word">TERRA NOVA</span><span class="logo__sub">земельный капитал</span></a></div></header>'
        . '<main class="section"><div class="wrap"><div class="measure">'
        . '<h1>' . tn_h($title) . '</h1><p class="lead" style="margin-top:24px">' . tn_h($text) . '</p>'
        . '<p style="margin-top:24px">Напишите на <a href="mailto:' . tn_h($contact) . '">' . tn_h($contact) . '</a> и укажите номер заказа из письма. Пришлю новую ссылку.</p>'
        . '</div></div></main></body></html>';
    exit;
}

$raw = (string)($_GET['t'] ?? '');
if (!preg_match('/^[A-Za-z0-9_-]{40,64}$/', $raw)) {
    download_page(404, 'Ссылка не найдена', 'Похоже, ссылка скопировалась не целиком.');
}

if (tn_rate_limited('download', 10, 60)) {
    download_page(429, 'Слишком много попыток', 'Попробуйте еще раз через пару минут.');
}
tn_log('download', '');

$db = tn_db();
$st = $db->prepare(
    "SELECT t.id, t.order_id, t.expires_at, t.max_downloads, t.downloads, t.revoked_at,
            (t.expires_at > NOW()) AS alive, o.status, o.guide_code
     FROM download_tokens t JOIN guide_orders o ON o.id = t.order_id
     WHERE t.token_hash=? LIMIT 1"
);
$st->execute([hash('sha256', $raw)]);
$t = $st->fetch();

if (!$t || $t['status'] !== 'paid' || $t['revoked_at'] !== null) {
    download_page(404, 'Ссылка не работает', 'Эта ссылка больше не действует.');
}
if (!(int)$t['alive']) {
    download_page(410, 'Срок ссылки закончился', 'Ссылка была рабочей 7 дней, и этот срок прошел.');
}
if ((int)$t['downloads'] >= (int)$t['max_downloads']) {
    download_page(410, 'Скачиваний больше не осталось', 'По этой ссылке материалы уже скачали максимальное число раз.');
}

// Файл из каталога: только имя без путей, разрешенные расширения PDF, XLSX и ZIP, только внутри guides_dir
$allowedMime = [
    'pdf'  => 'application/pdf',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'zip'  => 'application/zip',
];
$guide = tn_guides_catalog()[(string)$t['guide_code']] ?? null;
$file = (string)($guide['file'] ?? '');
$dir = realpath((string)(tn_config()['guides_dir'] ?? ''));
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$validName = preg_match('/^[A-Za-z0-9._-]{1,120}\.(pdf|xlsx|zip)$/i', $file) === 1 && isset($allowedMime[$ext]);
$path = ($dir && $validName) ? realpath($dir . DIRECTORY_SEPARATOR . $file) : false;
if (!$path || strpos($path, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path) || !is_readable($path)) {
    tn_log('download_missing', 'order#' . $t['order_id']);
    tn_notify_telegram_text('Нет файла материала для заказа № ' . $t['order_id'] . '. Проверьте папку с материалами на сервере.');
    download_page(503, 'Файл временно недоступен', 'Я уже получила сигнал и скоро все поправлю.');
}

// Счетчик увеличиваем атомарно: два параллельных запроса не обойдут лимит
$st = $db->prepare(
    'UPDATE download_tokens SET downloads=downloads+1, last_download_at=NOW()
     WHERE id=? AND revoked_at IS NULL AND expires_at > NOW() AND downloads < max_downloads'
);
$st->execute([$t['id']]);
if ($st->rowCount() === 0) {
    download_page(410, 'Скачиваний больше не осталось', 'По этой ссылке материалы уже скачали максимальное число раз.');
}
tn_log('download_ok', 'order#' . $t['order_id']);

$name = 'terranova-' . (string)$t['guide_code'] . '.' . $ext;
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: ' . $allowedMime[$ext]);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
readfile($path);
exit;
