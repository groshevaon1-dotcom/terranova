<?php
// Сверка с ЮKassa по расписанию. Только из командной строки (cron), из браузера не работает.
//  1) платежи в статусе pending старше 15 минут: спрашиваем ЮKassa и доводим статус;
//  2) оплаченные заказы, письмо по которым не ушло: пробуем отправить еще раз (до 5 попыток);
//  3) заказы без платежа (new) старше суток помечаем failed.
// Строка для crontab (НЕ установлена, ставит владелец):
//   15 * * * * /usr/bin/php /var/www/terranova/api/reconcile.php >/dev/null 2>&1
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/_guides.php';

$db = tn_db();
$fixed = 0; $resent = 0; $stale = 0; $errors = 0;

// 1) Зависшие платежи
$st = $db->query(
    "SELECT id, provider_payment_id FROM guide_orders
     WHERE status='pending' AND provider_payment_id IS NOT NULL
       AND created_at < (NOW() - INTERVAL 15 MINUTE)
       AND created_at > (NOW() - INTERVAL 8 DAY)
     ORDER BY id LIMIT 200"
);
foreach ($st->fetchAll() as $o) {
    try {
        [$http, $payment] = tn_yk_request('GET', '/payments/' . rawurlencode((string)$o['provider_payment_id']));
        if ($http !== 200) { $errors++; continue; }
        $res = tn_sync_payment($payment);
        if ($res === 'paid' || $res === 'canceled') {
            $fixed++;
            if ($res === 'paid') tn_notify_telegram_text('Сверка: заказ № ' . $o['id'] . ' оплачен, вебхук не дошел. Расхождение устранено.');
        }
    } catch (Throwable $e) {
        $errors++;
        tn_log('reconcile_error', 'order#' . $o['id'] . ' ' . substr($e->getMessage(), 0, 120));
    }
}

// 2) Оплачено, но письмо не ушло
$st = $db->query(
    "SELECT id FROM guide_orders
     WHERE status='paid' AND delivered_at IS NULL AND delivery_attempts < 5
     ORDER BY id LIMIT 50"
);
foreach ($st->fetchAll() as $o) {
    if (tn_deliver_order((int)$o['id'])) $resent++;
}

// 3) Брошенные заказы
$stale = $db->exec(
    "UPDATE guide_orders SET status='failed'
     WHERE status='new' AND created_at < (NOW() - INTERVAL 1 DAY)"
) ?: 0;

tn_log('reconcile', "fixed=$fixed resent=$resent stale=$stale errors=$errors");
echo "fixed=$fixed resent=$resent stale=$stale errors=$errors\n";
