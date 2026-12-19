<?php
// Покупка цифровых материалов: проверка формы -> согласие -> заказ -> платеж в ЮKassa -> переход на оплату.
// Цена берется из каталога на сервере. Данные карты к нам не попадают.
declare(strict_types=1);
require __DIR__ . '/_guides.php';

function back_to_materials(string $code, string $err): void
{
    $q = http_build_query(['err' => $err, 'g' => preg_match('/^[a-z0-9-]{2,64}$/', $code) ? $code : '']);
    header('Location: /materials/?' . $q . '#buy');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: /materials/');
    exit;
}

$code = trim((string)($_POST['guide'] ?? ''));

// --- Защита: CSRF, ловушка для ботов, частота ---
if (!tn_csrf_ok()) back_to_materials($code, 'session');
if (trim((string)($_POST['website'] ?? '')) !== '') back_to_materials($code, 'session'); // скрытое поле, человек его не видит
if (tn_rate_limited('guide_order', 3, 10)) back_to_materials($code, 'too_many');
tn_log('guide_order', '');

// --- Поля ---
$email = trim((string)($_POST['email'] ?? ''));
$name  = trim((string)($_POST['name'] ?? ''));
$consent_pd = !empty($_POST['consent_pd']);

$guide = tn_guide_for_sale($code);
if (!$guide) back_to_materials($code, 'no_guide');
if ($email === '' || mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) {
    back_to_materials($code, 'email');
}
if (!$consent_pd) back_to_materials($code, 'no_consent');

$price = (int)$guide['price_rub'];
$amount = number_format($price, 2, '.', '');
$title = mb_substr((string)$guide['title'], 0, 200);

// --- Запись в базу ---
try {
    $db = tn_db();
    $db->beginTransaction();

    $st = $db->prepare(
        'INSERT INTO people (name, contact_phone, contact_telegram, contact_email, source, created_at)
         VALUES (?,?,?,?,?,NOW())'
    );
    $st->execute([mb_substr($name, 0, 255), null, null, mb_substr($email, 0, 255), 'materials']);
    $personId = (int)$db->lastInsertId();

    $publicToken = bin2hex(random_bytes(16));
    $idemKey = tn_uuid4();
    $st = $db->prepare(
        "INSERT INTO guide_orders (public_token, person_id, guide_code, guide_title, amount, currency, email, status, idempotence_key, created_at)
         VALUES (?,?,?,?,?,'RUB',?,'new',?,NOW())"
    );
    $st->execute([$publicToken, $personId, $code, $title, $amount, mb_substr($email, 0, 255), $idemKey]);
    $orderId = (int)$db->lastInsertId();

    // Согласие на обработку данных — отдельный документ /soglasie/, отдельная галочка
    $st = $db->prepare(
        'INSERT INTO consents (person_id, order_id, purpose, given, doc_version, page_url, ip, user_agent, given_at)
         VALUES (?,?,?,?,?,?,?,?,NOW())'
    );
    $st->execute([
        $personId, $orderId, 'processing', 1, TN_CONSENT_VERSION, '/materials/',
        mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ]);

    $db->commit();
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    tn_log('guide_order_error', substr($e->getMessage(), 0, 200));
    back_to_materials($code, 'db');
}

// --- Платеж в ЮKassa ---
$payload = [
    'amount' => ['value' => $amount, 'currency' => 'RUB'],
    'capture' => true,
    'confirmation' => [
        'type' => 'redirect',
        'return_url' => tn_site_url() . '/guides/thanks/?o=' . $publicToken,
    ],
    'description' => mb_substr('Цифровой материал «' . $title . '», заказ № ' . $orderId, 0, 128),
    'metadata' => ['order_id' => (string)$orderId],
    // Чек по 54-ФЗ через «Чеки от ЮKassa»
    'receipt' => [
        'customer' => ['email' => $email],
        'items' => [[
            'description' => mb_substr($title . ' (цифровые материалы)', 0, 128),
            'quantity' => '1.00',
            'amount' => ['value' => $amount, 'currency' => 'RUB'],
            'vat_code' => 1,                 // без НДС: УСН
            'payment_mode' => 'full_payment',
            // ВНИМАНИЕ: признак предмета расчета согласовать с бухгалтером.
            // Варианты: 'service' (услуга) или 'intellectual_activity' (результат интеллектуальной деятельности).
            'payment_subject' => (string)(tn_config()['yookassa']['payment_subject'] ?? 'service'),
        ]],
        'tax_system_code' => 2,              // УСН «доходы»
    ],
];

try {
    [$http, $resp] = tn_yk_request('POST', '/payments', $payload, $idemKey);
} catch (Throwable $e) {
    tn_log('yk_create_error', 'order#' . $orderId . ' ' . substr($e->getMessage(), 0, 120));
    back_to_materials($code, 'pay');
}

$paymentId = (string)($resp['id'] ?? '');
$confirmUrl = (string)($resp['confirmation']['confirmation_url'] ?? '');
if ($http !== 200 || $paymentId === '' || !preg_match('#^https://([a-z0-9-]+\.)*(yookassa|yoomoney)\.ru/#i', $confirmUrl)) {
    tn_log('yk_create_error', 'order#' . $orderId . ' http ' . $http . ' ' . substr((string)($resp['code'] ?? ''), 0, 60));
    back_to_materials($code, 'pay');
}

try {
    tn_db()->prepare("UPDATE guide_orders SET provider_payment_id=?, status='pending' WHERE id=? AND status='new'")
        ->execute([$paymentId, $orderId]);
} catch (Throwable $e) {
    tn_log('guide_order_error', 'order#' . $orderId . ' save payment id');
    back_to_materials($code, 'db');
}

tn_log('yk_created', 'order#' . $orderId);
header('Location: ' . $confirmUrl, true, 303);
exit;
