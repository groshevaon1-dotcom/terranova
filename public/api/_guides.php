<?php
// Общий код для продажи гайдов: каталог, ЮKassa, заказы, ссылки на скачивание, письма.
// Подключается из payment-create.php, payment-webhook.php, reconcile.php, download.php
// и страниц /guides/. Напрямую из браузера не открывается.
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_mailer.php';

const TN_YOOKASSA_API = 'https://api.yookassa.ru/v3';

function tn_h(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function tn_site_url(): string
{
    return rtrim((string)(tn_config()['site_url'] ?? 'https://terranov.ru'), '/');
}

// ---------------------------------------------------------------------------
// Каталог гайдов: public/data/guides.json. Цена берется только отсюда, не из формы.
// ---------------------------------------------------------------------------
function tn_guides_catalog(): array
{
    static $list = null;
    if ($list !== null) return $list;
    $raw = @file_get_contents(__DIR__ . '/../data/guides.json');
    $data = $raw !== false ? json_decode($raw, true) : null;
    $list = [];
    foreach ((array)($data['guides'] ?? []) as $g) {
        if (!is_array($g) || empty($g['code']) || !preg_match('/^[a-z0-9-]{2,64}$/', (string)$g['code'])) continue;
        $list[(string)$g['code']] = $g;
    }
    return $list;
}

/** Гайд, который можно купить прямо сейчас, или null. Примеры продаются только при allow_example_guides. */
function tn_guide_for_sale(string $code): ?array
{
    $g = tn_guides_catalog()[$code] ?? null;
    if (!$g || empty($g['active'])) return null;
    if (!empty($g['example']) && empty(tn_config()['allow_example_guides'])) return null;
    $price = (int)($g['price_rub'] ?? 0);
    if ($price < 1 || $price > 100000) return null;
    return $g;
}

function tn_rub(int $v): string { return number_format($v, 0, ',', ' ') . ' ₽'; }

// ---------------------------------------------------------------------------
// Ограничение частоты по журналу, как в submit.php
// ---------------------------------------------------------------------------
function tn_rate_limited(string $event, int $perMinute, int $perHour): bool
{
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $st = tn_db()->prepare(
            "SELECT
               SUM(at > (NOW() - INTERVAL 1 MINUTE)) AS m,
               COUNT(*) AS h
             FROM access_log WHERE event=? AND ip=? AND at > (NOW() - INTERVAL 1 HOUR)"
        );
        $st->execute([$event, $ip]);
        $r = $st->fetch() ?: ['m' => 0, 'h' => 0];
        return (int)$r['m'] >= $perMinute || (int)$r['h'] >= $perHour;
    } catch (Throwable $e) {
        return false; // журнал недоступен — не блокируем покупку
    }
}

// ---------------------------------------------------------------------------
// CSRF для форм на страницах /guides/
// ---------------------------------------------------------------------------
function tn_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_name('tn_s');
    session_start();
}

function tn_csrf_token(): string
{
    tn_session_start();
    if (empty($_SESSION['csrf_guides'])) $_SESSION['csrf_guides'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf_guides'];
}

function tn_csrf_ok(): bool
{
    tn_session_start();
    return isset($_POST['csrf'], $_SESSION['csrf_guides'])
        && is_string($_POST['csrf'])
        && hash_equals($_SESSION['csrf_guides'], $_POST['csrf']);
}

// ---------------------------------------------------------------------------
// ЮKassa API v3
// ---------------------------------------------------------------------------
/** @return array{0:int,1:array} HTTP-код и разобранный JSON */
function tn_yk_request(string $method, string $path, ?array $body = null, ?string $idempotenceKey = null): array
{
    $c = (array)(tn_config()['yookassa'] ?? []);
    if (empty($c['shop_id']) || empty($c['secret_key'])) throw new RuntimeException('yookassa not configured');

    $headers = ['Content-Type: application/json'];
    if ($idempotenceKey !== null) $headers[] = 'Idempotence-Key: ' . $idempotenceKey;

    $base = rtrim((string)($c['api_base'] ?? TN_YOOKASSA_API), '/'); // api_base меняют только для тестов
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERPWD => $c['shop_id'] . ':' . $c['secret_key'],
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_errno($ch);
    curl_close($ch);
    if ($resp === false || $err) throw new RuntimeException('yookassa network error ' . $err);
    $json = json_decode((string)$resp, true);
    return [$code, is_array($json) ? $json : []];
}

function tn_uuid4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

// ---------------------------------------------------------------------------
// IP-адреса, с которых ЮKassa шлет уведомления (https://yookassa.ru/developers/using-api/webhooks)
// Перед запуском сверить со свежей документацией.
// ---------------------------------------------------------------------------
const TN_YOOKASSA_IPS = [
    '185.71.76.0/27',
    '185.71.77.0/27',
    '77.75.153.0/25',
    '77.75.156.11/32',
    '77.75.156.35/32',
    '77.75.154.128/25',
    '2a02:5180::/32',
];

function tn_ip_in_cidr(string $ip, string $cidr): bool
{
    [$net, $bits] = explode('/', $cidr) + [1 => null];
    $ipBin = @inet_pton($ip);
    $netBin = @inet_pton($net);
    if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) return false;
    $bits = $bits === null ? strlen($ipBin) * 8 : (int)$bits;
    $bytes = intdiv($bits, 8);
    if (strncmp($ipBin, $netBin, $bytes) !== 0) return false;
    $rest = $bits % 8;
    if ($rest === 0) return true;
    $mask = (0xff << (8 - $rest)) & 0xff;
    return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
}

function tn_is_yookassa_ip(string $ip): bool
{
    foreach (TN_YOOKASSA_IPS as $cidr) if (tn_ip_in_cidr($ip, $cidr)) return true;
    return false;
}

// ---------------------------------------------------------------------------
// Заказы
// ---------------------------------------------------------------------------
function tn_order_by_payment(string $paymentId): ?array
{
    $st = tn_db()->prepare('SELECT * FROM guide_orders WHERE provider_payment_id=? LIMIT 1');
    $st->execute([$paymentId]);
    return $st->fetch() ?: null;
}

function tn_order_by_public(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
    $st = tn_db()->prepare('SELECT * FROM guide_orders WHERE public_token=? LIMIT 1');
    $st->execute([$token]);
    return $st->fetch() ?: null;
}

/**
 * Привести заказ в соответствие со статусом платежа, который мы САМИ запросили у ЮKassa.
 * Вызывается из вебхука и из reconcile.php. Повторный вызов ничего не ломает.
 * Возвращает короткое имя действия для журнала.
 */
function tn_sync_payment(array $payment): string
{
    $pid = (string)($payment['id'] ?? '');
    if ($pid === '') return 'no_id';
    $order = tn_order_by_payment($pid);
    if (!$order) return 'unknown_payment';

    $status = (string)($payment['status'] ?? '');
    $db = tn_db();

    if ($status === 'succeeded' && !empty($payment['paid'])) {
        $amount = (string)($payment['amount']['value'] ?? '');
        $currency = (string)($payment['amount']['currency'] ?? '');
        if (tn_money_cmp($amount, (string)$order['amount']) !== 0 || $currency !== $order['currency']) {
            tn_log('pay_amount_mismatch', 'order#' . $order['id']);
            return 'amount_mismatch';
        }
        $st = $db->prepare(
            "UPDATE guide_orders SET status='paid', paid_at=NOW()
             WHERE id=? AND status IN ('new','pending','failed')"
        );
        $st->execute([$order['id']]);
        if ($st->rowCount() > 0) {
            tn_log('pay_succeeded', 'order#' . $order['id']);
            tn_notify_telegram_text('Оплачен материал, заказ № ' . $order['id'] . "\nОткрыть: " . tn_site_url() . '/admin/');
            tn_deliver_order((int)$order['id']);
            return 'paid';
        }
        return 'already';
    }

    if ($status === 'canceled') {
        $st = $db->prepare("UPDATE guide_orders SET status='failed' WHERE id=? AND status IN ('new','pending')");
        $st->execute([$order['id']]);
        if ($st->rowCount() > 0) tn_log('pay_canceled', 'order#' . $order['id']);
        return 'canceled';
    }

    return 'still_' . preg_replace('/[^a-z_]/', '', $status);
}

/** Сравнение денежных сумм вида "990.00" без float. */
function tn_money_cmp(string $a, string $b): int
{
    $norm = static function (string $v): int {
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $v)) return -1;
        [$r, $k] = array_pad(explode('.', $v), 2, '0');
        return (int)$r * 100 + (int)str_pad($k, 2, '0');
    };
    return $norm($a) <=> $norm($b);
}

/** Полный возврат: заказ refunded, ссылки гасим. Частичный возврат только пишем в журнал. */
function tn_sync_refund(array $refund): string
{
    if (($refund['status'] ?? '') !== 'succeeded') return 'refund_not_succeeded';
    $order = tn_order_by_payment((string)($refund['payment_id'] ?? ''));
    if (!$order) return 'unknown_payment';
    $amount = (string)($refund['amount']['value'] ?? '');
    if (tn_money_cmp($amount, (string)$order['amount']) !== 0) {
        tn_log('refund_partial', 'order#' . $order['id']);
        return 'partial';
    }
    $db = tn_db();
    $st = $db->prepare("UPDATE guide_orders SET status='refunded', refunded_at=NOW() WHERE id=? AND status<>'refunded'");
    $st->execute([$order['id']]);
    $db->prepare('UPDATE download_tokens SET revoked_at=NOW() WHERE order_id=? AND revoked_at IS NULL')
       ->execute([$order['id']]);
    if ($st->rowCount() > 0) {
        tn_log('refund_succeeded', 'order#' . $order['id']);
        tn_notify_telegram_text('Возврат по материалу, заказ № ' . $order['id']);
    }
    return 'refunded';
}

// ---------------------------------------------------------------------------
// Ссылка на скачивание и письмо
// ---------------------------------------------------------------------------
/** Новая ссылка для оплаченного заказа. В базе только хеш, сам токен уходит в письмо. */
function tn_issue_download_token(int $orderId): string
{
    $c = tn_config();
    $days = max(1, (int)($c['download_ttl_days'] ?? 7));
    $max = max(1, (int)($c['download_max'] ?? 5));
    $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $st = tn_db()->prepare(
        'INSERT INTO download_tokens (order_id, token_hash, expires_at, max_downloads, downloads, created_at)
         VALUES (?,?,NOW() + INTERVAL ? DAY,?,0,NOW())'
    );
    $st->execute([$orderId, hash('sha256', $raw), $days, $max]);
    return $raw;
}

/** Отправить покупателю ссылку и условия возврата. true — письмо ушло. */
function tn_deliver_order(int $orderId): bool
{
    $db = tn_db();
    $st = $db->prepare("SELECT * FROM guide_orders WHERE id=? AND status='paid' LIMIT 1");
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o || empty($o['email'])) return false;

    // Прежние недоставленные ссылки гасим, чтобы живой была одна
    $db->prepare('UPDATE download_tokens SET revoked_at=NOW() WHERE order_id=? AND revoked_at IS NULL AND downloads=0')
       ->execute([$orderId]);
    $token = tn_issue_download_token($orderId);
    $link = tn_site_url() . '/api/download.php?t=' . $token;

    [$subject, $text, $html] = tn_delivery_email($o, $link);
    $ok = tn_send_mail((string)$o['email'], $subject, $text, $html);
    if ($ok) {
        $db->prepare('UPDATE guide_orders SET delivered_at=NOW(), delivery_attempts=delivery_attempts+1 WHERE id=?')
           ->execute([$orderId]);
    } else {
        $db->prepare('UPDATE guide_orders SET delivery_attempts=delivery_attempts+1 WHERE id=?')
           ->execute([$orderId]);
        tn_notify_telegram_text('Не ушло письмо с материалами, заказ № ' . $orderId . '. Повторю при сверке, проверьте почту сайта.');
    }
    return $ok;
}

/** Текст письма. Условия возврата написаны полностью: так требует п. 4 ст. 26.1 ЗоЗПП. */
function tn_delivery_email(array $o, string $link): array
{
    $c = tn_config();
    $days = max(1, (int)($c['download_ttl_days'] ?? 7));
    $max = max(1, (int)($c['download_max'] ?? 5));
    $contact = (string)($c['guides_contact_email'] ?? 'info@terranov.ru');
    $site = tn_site_url();
    $title = (string)$o['guide_title'];
    $code = (string)($o['guide_code'] ?? '');
    $item = tn_guides_catalog()[$code] ?? null;
    $format = (string)($item['format'] ?? 'PDF / XLSX / ZIP');
    $sum = tn_rub((int)round((float)$o['amount']));
    $n = (int)$o['id'];

    $subject = 'Ваши материалы «' . $title . '», заказ № ' . $n;

    $text = "Здравствуйте!\n\n"
        . "Спасибо за покупку. Материалы «{$title}» (формат: {$format}) можно скачать по ссылке:\n{$link}\n\n"
        . "Ссылка работает {$days} дней, скачать можно до {$max} раз. Если ссылка перестала работать, напишите на {$contact}, пришлю новую.\n\n"
        . "Заказ № {$n}, сумма {$sum}, НДС не облагается. Кассовый чек придет отдельным письмом от ЮKassa.\n\n"
        . "УСЛОВИЯ ВОЗВРАТА\n"
        . "1. В течение 7 календарных дней с момента оплаты можно вернуть деньги полностью, если файл по ссылке еще ни разу не скачивали. Достаточно написать на {$contact} с той почты, на которую пришли материалы, и указать номер заказа. Причину объяснять не нужно.\n"
        . "2. После первого скачивания материалы считаются переданными, и деньги за них уже не возвращаются. Факт скачивания фиксируется на сервере.\n"
        . "3. Если возврат положен, деньги вернутся тем же способом, которым вы платили, через ЮKassa, в течение 10 календарных дней после письма. Банку может понадобиться еще несколько дней, чтобы зачислить их.\n"
        . "4. После возврата ссылка перестает работать.\n"
        . "5. Если файл поврежден, не открывается или ссылка не работает, в течение 30 дней заменю файл на исправный или верну деньги, на ваш выбор.\n\n"
        . "Материалы можно использовать для себя. Пересылать, публиковать и продавать их нельзя. Полные условия: {$site}/oferta/\n\n"
        . "Ольга Грошева, Terra Nova\n"
        . "ИП Грошева Ольга Николаевна, ИНН 371501385780, ОГРНИП 326784700130136\n"
        . "Это служебное письмо о вашем заказе. Рекламу по этому адресу я не отправляю.\n";

    // HTML по разделу Email Дизайн-системы v3: таблицы, инлайн-стили, одна колонка 620 px
    $hl = tn_h($link);
    $hc = tn_h($contact);
    $hs = tn_h($site);
    $hf = tn_h($format);
    $sans = "'IBM Plex Sans',Arial,Helvetica,sans-serif";
    $serif = "Literata,Georgia,'Times New Roman',serif";
    $p = 'margin:0 0 16px;font-family:' . $sans . ';font-size:16px;line-height:1.65;color:#1B221C;';
    $li = 'margin:0 0 10px;font-family:' . $sans . ';font-size:15px;line-height:1.6;color:#1B221C;';
    $a = 'color:#2C6382;text-decoration:underline;';
    $html = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light only">'
        . '<title>' . tn_h($subject) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#F4F3EE;">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">Ссылка на материалы «' . tn_h($title) . '» внутри письма.</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F4F3EE;"><tr><td align="center" style="padding:32px 12px;">'
        . '<table role="presentation" width="620" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:620px;background:#FBFAF6;border:1px solid #D2D6C9;border-radius:16px;overflow:hidden;">'
        // шапка: полоса Хвоя со словесным знаком
        . '<tr><td bgcolor="#1E3D2B" style="background:#1E3D2B;padding:18px 26px;font-family:' . $serif . ';font-size:17px;font-weight:600;line-height:1;color:#F4F3EE;">Terra Nova</td></tr>'
        . '<tr><td style="padding:30px 26px 26px;">'
        . '<h1 style="margin:0 0 16px;font-family:' . $serif . ';font-weight:400;font-size:26px;line-height:1.2;color:#1B221C;">Ваши материалы «' . tn_h($title) . '» готовы</h1>'
        . '<p style="' . $p . '">Здравствуйте! Спасибо за покупку. Файл (' . $hf . ') можно скачать по кнопке ниже.</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 14px;"><tr>'
        . '<td align="center" bgcolor="#B2622D" style="background:#B2622D;border-radius:999px;">'
        . '<a href="' . $hl . '" style="display:block;padding:16px 24px;font-family:' . $sans . ';font-size:16px;font-weight:600;line-height:18px;color:#F4F3EE;text-decoration:none;border-radius:999px;">Скачать материалы</a>'
        . '</td></tr></table>'
        . '<p style="margin:0 0 22px;font-family:' . $sans . ';font-size:13px;line-height:1.6;color:#5C6659;">Если кнопка не нажимается, скопируйте ссылку:<br><a href="' . $hl . '" style="' . $a . 'word-break:break-all;">' . $hl . '</a></p>'
        . '<p style="' . $p . '">Ссылка работает ' . $days . ' дней, скачать можно до ' . $max . ' раз. Если ссылка перестала работать, напишите на <a href="mailto:' . $hc . '" style="' . $a . '">' . $hc . '</a>, пришлю новую.</p>'
        // плашка с заказом: светлая хвоя из v3 (#CFE0C6, текст #2C5439)
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 22px;"><tr>'
        . '<td bgcolor="#CFE0C6" style="background:#CFE0C6;border-radius:12px;padding:18px;font-family:' . $sans . ';color:#2C5439;">'
        . '<div style="font-size:16px;font-weight:600;line-height:1.4;">Заказ № ' . $n . '</div>'
        . '<div style="font-size:15px;line-height:1.6;margin-top:6px;">Формат: ' . $hf . '. Сумма ' . tn_h($sum) . ', НДС не облагается. Кассовый чек придет отдельным письмом от ЮKassa.</div>'
        . '</td></tr></table>'
        . '<p style="margin:0 0 10px;font-family:' . $sans . ';font-size:16px;font-weight:600;line-height:1.4;color:#1B221C;">Условия возврата</p>'
        . '<ol style="margin:0 0 18px;padding-left:20px;">'
        . '<li style="' . $li . '">В течение 7 календарных дней с момента оплаты можно вернуть деньги полностью, если файл по ссылке еще ни разу не скачивали. Достаточно написать на ' . $hc . ' с той почты, на которую пришли материалы, и указать номер заказа. Причину объяснять не нужно.</li>'
        . '<li style="' . $li . '">После первого скачивания материалы считаются переданными, и деньги за них уже не возвращаются. Факт скачивания фиксируется на сервере.</li>'
        . '<li style="' . $li . '">Если возврат положен, деньги вернутся тем же способом, которым вы платили, через ЮKassa, в течение 10 календарных дней после письма. Банку может понадобиться еще несколько дней, чтобы зачислить их.</li>'
        . '<li style="' . $li . '">После возврата ссылка перестает работать.</li>'
        . '<li style="' . $li . '">Если файл поврежден, не открывается или ссылка не работает, в течение 30 дней заменю файл на исправный или верну деньги, на ваш выбор.</li>'
        . '</ol>'
        . '<p style="' . $p . '">Материалы можно использовать для себя. Пересылать, публиковать и продавать их нельзя. Полные условия: <a href="' . $hs . '/oferta/" style="' . $a . '">' . $hs . '/oferta/</a></p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #D2D6C9;font-size:0;line-height:0;height:1px;padding:0 0 20px;">&nbsp;</td></tr></table>'
        . '<p style="margin:0;font-family:' . $sans . ';font-size:15px;line-height:1.65;color:#333A31;">С уважением,<br>Ольга Грошева, Terra Nova</p>'
        . '</td></tr>'
        // подвал, как в v3: светлая полоса Ладога
        . '<tr><td bgcolor="#DDE7EC" style="background:#DDE7EC;padding:20px 26px;font-family:' . $sans . ';font-size:13px;line-height:1.7;color:#5C6659;">'
        . 'ИП Грошева Ольга Николаевна, ИНН 371501385780, ОГРНИП 326784700130136<br>'
        . '<a href="' . $hs . '/oferta/" style="' . $a . '">Оферта</a>&nbsp;&nbsp;&nbsp;<a href="' . $hs . '/privacy/" style="' . $a . '">Политика конфиденциальности</a>&nbsp;&nbsp;&nbsp;<a href="' . $hs . '" style="' . $a . '">terranov.ru</a><br>'
        . 'Это служебное письмо о вашем заказе. Рекламу по этому адресу я не отправляю.</td></tr>'
        . '</table></td></tr></table></body></html>';

    return [$subject, $text, $html];
}

/** Уведомление в Telegram без персональных данных: только номер заказа. */
function tn_notify_telegram_text(string $text): void
{
    $c = tn_config();
    if (empty($c['telegram_token']) || empty($c['telegram_chat_id'])) return;
    $url = "https://api.telegram.org/bot{$c['telegram_token']}/sendMessage";
    $data = http_build_query(['chat_id' => $c['telegram_chat_id'], 'text' => $text]);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => $data,
        'timeout' => 5,
    ]]);
    @file_get_contents($url, false, $ctx);
}
