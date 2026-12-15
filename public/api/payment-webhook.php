<?php
// Уведомления ЮKassa. Подписи у них нет, поэтому:
// 1) принимаем запросы только с адресов ЮKassa;
// 2) тело уведомления не берем на веру — перезапрашиваем объект по id через API;
// 3) повтор того же события ничего не меняет (уникальный ключ в webhook_events).
declare(strict_types=1);
require __DIR__ . '/_guides.php';

function reply(int $code): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $code === 200 ? 'ok' : 'no';
    exit;
}

/** Записать событие. true — пришло впервые. */
function tn_webhook_claim(string $key, string $paymentId, string $event): bool
{
    $st = tn_db()->prepare(
        'INSERT IGNORE INTO webhook_events (event_key, provider_payment_id, event, received_at) VALUES (?,?,?,NOW())'
    );
    $st->execute([substr($key, 0, 150), substr($paymentId, 0, 64), substr($event, 0, 64)]);
    return $st->rowCount() > 0;
}

/** Если обработка упала, снимаем отметку, чтобы повтор от ЮKassa сработал. */
function tn_webhook_unclaim(string $key): void
{
    try {
        tn_db()->prepare('DELETE FROM webhook_events WHERE event_key=?')->execute([substr($key, 0, 150)]);
    } catch (Throwable $e) { /* не мешаем ответу */ }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405);

// Берем только REMOTE_ADDR. Если сайт когда-нибудь встанет за прокси или CDN,
// настройте real_ip в nginx, а X-Forwarded-For здесь не читайте.
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (!tn_is_yookassa_ip($ip)) {
    tn_log('webhook_forbidden', 'bad source');
    reply(403);
}

$raw = file_get_contents('php://input', false, null, 0, 65536);
$n = json_decode((string)$raw, true);
$event = (string)($n['event'] ?? '');
$objId = (string)($n['object']['id'] ?? '');
if (!is_array($n) || ($n['type'] ?? '') !== 'notification' || $event === '' || !preg_match('/^[A-Za-z0-9-]{10,64}$/', $objId)) {
    tn_log('webhook_bad', 'malformed');
    reply(400);
}

$key = '';
try {
    if (in_array($event, ['payment.succeeded', 'payment.canceled', 'payment.waiting_for_capture'], true)) {
        [$http, $payment] = tn_yk_request('GET', '/payments/' . rawurlencode($objId));
        if ($http !== 200 || ($payment['id'] ?? '') !== $objId) {
            tn_log('webhook_refetch_fail', 'http ' . $http);
            reply(500); // ЮKassa повторит позже
        }
        $key = 'payment:' . $objId . ':' . (string)($payment['status'] ?? '');
        if (!tn_webhook_claim($key, $objId, $event)) reply(200);
        $res = tn_sync_payment($payment);
        tn_log('webhook', $event . ' ' . $res);
        reply(200);
    }

    if ($event === 'refund.succeeded') {
        [$http, $refund] = tn_yk_request('GET', '/refunds/' . rawurlencode($objId));
        if ($http !== 200 || ($refund['id'] ?? '') !== $objId) {
            tn_log('webhook_refetch_fail', 'refund http ' . $http);
            reply(500);
        }
        $key = 'refund:' . $objId . ':' . (string)($refund['status'] ?? '');
        if (!tn_webhook_claim($key, (string)($refund['payment_id'] ?? ''), $event)) reply(200);
        $res = tn_sync_refund($refund);
        tn_log('webhook', $event . ' ' . $res);
        reply(200);
    }

    tn_log('webhook', 'ignored ' . substr($event, 0, 60));
    reply(200);
} catch (Throwable $e) {
    if ($key !== '') tn_webhook_unclaim($key);
    tn_log('webhook_error', substr($e->getMessage(), 0, 200));
    reply(500);
}
