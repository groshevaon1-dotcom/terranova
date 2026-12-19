<?php
// Выдача бесплатных PDF-материалов Terra Nova строго на e-mail (152-ФЗ и 38-ФЗ).
// POST: валидация email + обязательного согласия на ПДн + необязательного согласия на рассылку,
//       запись лида в БД и резервный журнал, отправка фирменного письма со ссылкой на PDF (24 часа).
// GET ?dl=<token>: проверка подписи и отдача PDF.
declare(strict_types=1);

const TN_FREE_TOKEN_TTL = 86400; // 24 часа

function tn_free_substr(string $s, int $start, int $len): string {
    return function_exists('mb_substr') ? mb_substr($s, $start, $len, 'UTF-8') : substr($s, $start, $len);
}

function tn_free_strlen(string $s): int {
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function tn_free_h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function tn_free_catalog(): array {
    return [
        'karta-proverki' => [
            'title'    => 'Карта проверки участка',
            'file'     => '01_Karta_proverki_uchastka_Terra_Nova.pdf',
            'download' => 'Terra-Nova-Karta-proverki-uchastka.pdf',
        ],
        'zemlya-bez-torgov' => [
            'title'    => 'Земля у государства без торгов от 2 500 ₽: короткий маршрут',
            'file'     => '02_Zemlya_bez_torgov_korotkiy_marshrut_Terra_Nova.pdf',
            'download' => 'Terra-Nova-Zemlya-bez-torgov.pdf',
        ],
        '7-krasnyh-flagov' => [
            'title'    => '7 красных флагов на участке, из-за которых лучше пройти мимо',
            'file'     => '03_7_krasnyh_flagov_na_uchastke_Terra_Nova.pdf',
            'download' => 'Terra-Nova-7-krasnyh-flagov.pdf',
        ],
        'slovar-sokrashcheniy' => [
            'title'    => 'Словарь земельных сокращений на одном листе',
            'file'     => '04_Slovar_zemelnyh_sokrashcheniy_Terra_Nova.pdf',
            'download' => 'Terra-Nova-Slovar-zemelnyh-sokrashcheniy.pdf',
        ],
        '5-shagov-torgi' => [
            'title'    => '5 шагов перед первыми торгами на torgi.gov.ru',
            'file'     => '05_5_shagov_pered_torgami_torgi_gov_Terra_Nova.pdf',
            'download' => 'Terra-Nova-5-shagov-pered-torgami.pdf',
        ],
        'chek-list-proverki' => [
            'title'    => 'Чек-лист проверки участка',
            'file'     => '06_Chek_list_proverki_uchastka_Terra_Nova.pdf',
            'download' => 'Terra-Nova-Chek-list-proverki-uchastka.pdf',
        ],
    ];
}

function tn_free_try_config(): ?array {
    $path = '/opt/terranova-config/config.php';
    if (!is_file($path)) {
        return null;
    }
    try {
        $cfg = require $path;
        return is_array($cfg) ? $cfg : null;
    } catch (Throwable $e) {
        return null;
    }
}

function tn_free_secret(?array $cfg): string {
    if ($cfg !== null) {
        $parts = [
            (string)($cfg['free_token_secret'] ?? ''),
            (string)($cfg['admin_hash'] ?? ''),
            (string)($cfg['db_pass'] ?? ''),
        ];
        $joined = implode('|', array_filter($parts));
        if ($joined !== '') {
            return hash('sha256', 'tn-free-v1|' . $joined, true);
        }
    }
    return hash('sha256', 'tn-free-local|' . __FILE__, true);
}

function tn_b64u_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function tn_b64u_decode(string $data): ?string {
    $pad = strlen($data) % 4;
    if ($pad > 0) $data .= str_repeat('=', 4 - $pad);
    $raw = base64_decode(strtr($data, '-_', '+/'), true);
    return $raw === false ? null : $raw;
}

function tn_free_make_token(string $slug, ?array $cfg): string {
    $payload = json_encode(['s' => $slug, 'exp' => time() + TN_FREE_TOKEN_TTL], JSON_UNESCAPED_SLASHES);
    $b64 = tn_b64u_encode((string)$payload);
    $sig = tn_b64u_encode(hash_hmac('sha256', $b64, tn_free_secret($cfg), true));
    return $b64 . '.' . $sig;
}

function tn_free_verify_token(string $token, ?array $cfg): ?string {
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) return null;
    [$b64, $sig] = $parts;
    $expected = tn_b64u_encode(hash_hmac('sha256', $b64, tn_free_secret($cfg), true));
    if (!hash_equals($expected, $sig)) return null;
    $raw = tn_b64u_decode($b64);
    if ($raw === null) return null;
    $data = json_decode($raw, true);
    if (!is_array($data)) return null;
    $slug = (string)($data['s'] ?? '');
    $exp = (int)($data['exp'] ?? 0);
    if ($slug === '' || $exp < time()) return null;
    $cat = tn_free_catalog();
    return isset($cat[$slug]) ? $slug : null;
}

function tn_free_json(int $status, array $payload): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function tn_free_bool($v): bool {
    if (is_bool($v)) return $v;
    if (is_int($v)) return $v === 1;
    $s = strtolower(trim((string)$v));
    return in_array($s, ['1', 'true', 'on', 'yes'], true);
}

function tn_free_append_log(array $record, ?array $cfg): void {
    $candidates = [];
    if ($cfg !== null && !empty($cfg['free_leads_log'])) {
        $candidates[] = (string)$cfg['free_leads_log'];
    }
    $candidates[] = '/opt/terranova-data/free-leads.jsonl';
    $candidates[] = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'terranova-free-leads.jsonl';

    $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    foreach ($candidates as $path) {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            $ok = @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
            if ($ok !== false) {
                @chmod($path, 0640);
                return;
            }
        }
    }
}

function tn_free_build_email(string $name, string $title, string $fullUrl, bool $marketingConsent): array {
    $greet = $name !== '' ? "Здравствуйте, {$name}!" : 'Здравствуйте!';
    $subject = 'Ваш материал от Terra Nova: «' . $title . '»';
    $footerNote = $marketingConsent
        ? 'Вы разрешили получать полезные разборы Terra Nova. Отписаться можно в любой момент, ответив на это письмо словом «Отписка».'
        : 'Вы получили это письмо, потому что запросили материал на terranov.ru. Другие письма без вашего согласия приходить не будут.';

    $text = "{$greet}\n\n"
        . "Вот ваш бесплатный одностраничный материал «{$title}».\n"
        . "Скачать PDF можно по ссылке (действует 24 часа):\n"
        . "{$fullUrl}\n\n"
        . "Если захотите разобраться глубже или разобрать конкретный участок, все материалы и разборы есть на https://terranov.ru/materials/ и в Telegram-канале https://t.me/terranova_zemlya\n\n"
        . "Ольга Грошева, Terra Nova, info@terranov.ru\n\n"
        . "{$footerNote}\n";

    $hGreet = tn_free_h($greet);
    $hTitle = tn_free_h($title);
    $hUrl = tn_free_h($fullUrl);
    $hFooter = tn_free_h($footerNote);
    $hSubject = tn_free_h($subject);

    $html = '<!doctype html><html lang="ru"><head>'
        . '<meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light only">'
        . '<title>' . $hSubject . '</title>'
        . '</head><body style="margin:0;padding:0;background:#F4F3EE;">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">Ссылка на скачивание PDF «' . $hTitle . '» внутри письма.</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F4F3EE;">'
        . '<tr><td align="center" style="padding:32px 12px;">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#FBFAF6;border:1px solid #D2D6C9;border-radius:16px;overflow:hidden;">'
        . '<tr><td bgcolor="#1E3D2B" style="background:#1E3D2B;padding:18px 26px;font-family:Literata,Georgia,\'Times New Roman\',serif;font-size:18px;font-weight:600;line-height:1.1;color:#F4F3EE;">Terra Nova</td></tr>'
        . '<tr><td style="padding:28px 26px 26px;">'
        . '<p style="margin:0 0 14px;font-family:\'IBM Plex Sans\',Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#1B221C;">' . $hGreet . '</p>'
        . '<p style="margin:0 0 22px;font-family:\'IBM Plex Sans\',Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#1B221C;">Вот ваш бесплатный одностраничный материал <strong>«' . $hTitle . '»</strong>. Ссылка на скачивание действует 24 часа.</p>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;">'
        . '<tr><td align="center" bgcolor="#B2622D" style="background:#B2622D;border-radius:999px;">'
        . '<a href="' . $hUrl . '" style="display:inline-block;padding:14px 28px;font-family:\'IBM Plex Sans\',Arial,Helvetica,sans-serif;font-size:16px;font-weight:600;line-height:1.2;color:#FFFFFF;text-decoration:none;border-radius:999px;">Скачать PDF</a>'
        . '</td></tr></table>'
        . '<p style="margin:0 0 24px;font-family:\'IBM Plex Sans\',Arial,Helvetica,sans-serif;font-size:13px;line-height:1.6;color:#5C6659;">Если кнопка не открывается, скопируйте ссылку в браузер:<br>'
        . '<a href="' . $hUrl . '" style="color:#2C6382;text-decoration:underline;word-break:break-all;">' . $hUrl . '</a></p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;">'
        . '<tr><td bgcolor="#F0EDE4" style="background:#F0EDE4;border:1px solid #DED9CD;border-radius:12px;padding:16px 18px;font-family:\'IBM Plex Sans\',Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#2E382F;">'
        . 'Если захотите разобраться глубже или разобрать конкретный участок, все материалы и разборы есть на '
        . '<a href="https://terranov.ru/materials/" style="color:#2C6382;text-decoration:underline;">terranov.ru/materials/</a>'
        . ' и в Telegram-канале '
        . '<a href="https://t.me/terranova_zemlya" style="color:#2C6382;text-decoration:underline;">t.me/terranova_zemlya</a>.'
        . '</td></tr></table>'
        . '<p style="margin:0 0 20px;font-family:\'IBM Plex Sans\',Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1B221C;">Ольга Грошева, Terra Nova, <a href="mailto:info@terranov.ru" style="color:#2C6382;text-decoration:underline;">info@terranov.ru</a></p>'
        . '<p style="margin:0;padding-top:16px;border-top:1px solid #E2DED4;font-family:\'IBM Plex Sans\',Arial,Helvetica,sans-serif;font-size:12px;line-height:1.55;color:#5C6659;">' . $hFooter . '</p>'
        . '</td></tr></table>'
        . '</td></tr></table></body></html>';

    return [
        'subject' => $subject,
        'text'    => $text,
        'html'    => $html,
    ];
}

// =====================================================================
// 1. GET ?dl=<token> : выдача PDF по подписанной ссылке
// =====================================================================
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['dl'])) {
    $cfg = tn_free_try_config();
    $slug = tn_free_verify_token((string)$_GET['dl'], $cfg);
    if ($slug === null) {
        http_response_code(410);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Ссылка на скачивание устарела или некорректна. Запросите файл повторно на terranov.ru/materials/.';
        exit;
    }
    $item = tn_free_catalog()[$slug];
    $dir = realpath(__DIR__ . '/../data/free-materials');
    $path = $dir ? realpath($dir . DIRECTORY_SEPARATOR . $item['file']) : false;
    if (!$path || strpos($path, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path) || !is_readable($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Файл временно недоступен.';
        exit;
    }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/pdf');
    header('Content-Length: ' . (string)filesize($path));
    header('Content-Disposition: attachment; filename="' . $item['download'] . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    readfile($path);
    exit;
}

// =====================================================================
// 2. POST : прием формы выдачи бесплатного материала строго на e-mail
// =====================================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    tn_free_json(405, ['ok' => false, 'error' => 'Используйте POST-запрос.']);
}

$rawBody = file_get_contents('php://input');
$ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (strpos($ct, 'application/json') !== false && is_string($rawBody) && $rawBody !== '') {
    $input = json_decode($rawBody, true);
    if (!is_array($input)) $input = [];
} else {
    $input = $_POST;
}

// Простая honeypot-защита от ботов
if (trim((string)($input['website'] ?? '')) !== '') {
    tn_free_json(400, ['ok' => false, 'error' => 'Проверка формы не пройдена.']);
}

$slug = trim((string)($input['slug'] ?? ''));
$email = trim((string)($input['email'] ?? ''));
$name = trim((string)($input['name'] ?? ''));
$name = preg_replace('/[\r\n]+/', ' ', $name) ?? '';
$pageUrl = trim((string)($input['page_url'] ?? '/materials/'));
if ($pageUrl === '' || $pageUrl[0] !== '/') {
    $pageUrl = '/materials/';
}
$pageUrl = tn_free_substr($pageUrl, 0, 200);

$pdnConsent = tn_free_bool($input['pdn_consent'] ?? false);
$marketingConsent = tn_free_bool($input['marketing_consent'] ?? false);

$catalog = tn_free_catalog();
if (!isset($catalog[$slug])) {
    tn_free_json(400, ['ok' => false, 'error' => 'Выбран неизвестный материал.']);
}
if ($email === '' || tn_free_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    tn_free_json(400, ['ok' => false, 'error' => 'Укажите корректный адрес электронной почты.']);
}
if (!$pdnConsent) {
    tn_free_json(400, ['ok' => false, 'error' => 'Без согласия на обработку персональных данных мы не сможем отправить файл.']);
}

$item = $catalog[$slug];
$cfg = tn_free_try_config();
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$ua = tn_free_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

$tz = new DateTimeZone('Europe/Moscow');
$nowMsk = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s P');

$consentVersion = '2026-12-19';

// Ограничение частоты и запись в основную БД (если на сервере подключен config.php)
if ($cfg !== null) {
    require_once __DIR__ . '/_db.php';
    $consentVersion = TN_CONSENT_VERSION;
    try {
        $db = tn_db();
        $st = $db->prepare(
            "SELECT COUNT(*) FROM access_log WHERE event='free_material' AND ip=? AND at > (NOW() - INTERVAL 1 MINUTE)"
        );
        $st->execute([$ip]);
        if ((int)$st->fetchColumn() >= 5) {
            tn_free_json(429, ['ok' => false, 'error' => 'Слишком много запросов подряд. Подождите минуту.']);
        }

        $db->beginTransaction();
        $st = $db->prepare(
            'INSERT INTO people (name, contact_phone, contact_telegram, contact_email, source, created_at)
             VALUES (?,NULL,NULL,?,?,NOW())'
        );
        $st->execute([
            tn_free_substr($name, 0, 255),
            tn_free_substr($email, 0, 255),
            'free:' . $slug,
        ]);
        $personId = (int)$db->lastInsertId();

        // Поддержка расширенной таблицы consents (с ip / user_agent) и базовой схемы
        try {
            $st = $db->prepare(
                'INSERT INTO consents (person_id, purpose, given, doc_version, page_url, ip, user_agent, given_at)
                 VALUES (?,?,?,?,?,?,?,NOW())'
            );
            $st->execute([$personId, 'processing', 1, TN_CONSENT_VERSION, $pageUrl, $ip, $ua]);
            $st->execute([$personId, 'marketing', $marketingConsent ? 1 : 0, TN_CONSENT_VERSION, $pageUrl, $ip, $ua]);
        } catch (Throwable $e) {
            $st = $db->prepare(
                'INSERT INTO consents (person_id, purpose, given, doc_version, page_url, given_at)
                 VALUES (?,?,?,?,?,NOW())'
            );
            $st->execute([$personId, 'processing', 1, TN_CONSENT_VERSION, $pageUrl]);
            $st->execute([$personId, 'marketing', $marketingConsent ? 1 : 0, TN_CONSENT_VERSION, $pageUrl]);
        }

        $db->commit();
        tn_log('free_material', $slug . ' marketing=' . ($marketingConsent ? '1' : '0'));
    } catch (Throwable $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        // Дублируем лид в резервный журнал ниже
    }
}

// Защищенный журнал лидов (вне веб-корня)
tn_free_append_log([
    'at_msk'            => $nowMsk,
    'email'             => $email,
    'name'              => $name,
    'slug'              => $slug,
    'pdn_consent'       => true,
    'marketing_consent' => $marketingConsent,
    'consent_version'   => $consentVersion,
    'page_url'          => $pageUrl,
    'ip'                => $ip,
    'ua'                => $ua,
], $cfg);

$token = tn_free_make_token($slug, $cfg);
$downloadPath = '/api/free-material.php?dl=' . rawurlencode($token);
$siteUrl = rtrim((string)($cfg['site_url'] ?? 'https://terranov.ru'), '/');
$fullUrl = $siteUrl . $downloadPath;

// Строгий режим доставки: ссылка на PDF уходит только в письме через SMTP
$mailError = 'Не удалось отправить письмо на указанный адрес. Проверьте e-mail или напишите на info@terranov.ru';
if ($cfg === null || empty($cfg['smtp']) || !is_array($cfg['smtp']) || empty($cfg['smtp']['pass']) || !is_file(__DIR__ . '/_mailer.php')) {
    if ($cfg !== null && function_exists('tn_log')) {
        tn_log('free_material_mail_fail', $slug . ' smtp_not_configured');
    }
    tn_free_json(500, ['ok' => false, 'error' => $mailError]);
}

require_once __DIR__ . '/_mailer.php';
try {
    $smtpCfg = $cfg['smtp'];
    $smtpCfg['from_name'] = 'Ольга Грошева, Terra Nova';
    if (empty($smtpCfg['site_url'])) {
        $smtpCfg['site_url'] = $siteUrl;
    }
    $mailer = new TnMailer($smtpCfg);
    $mail = tn_free_build_email($name, $item['title'], $fullUrl, $marketingConsent);
    $mailer->send($email, $mail['subject'], $mail['text'], $mail['html']);
    if (function_exists('tn_log')) {
        tn_log('free_material_mail_ok', $slug);
    }
} catch (Throwable $e) {
    if (function_exists('tn_log')) {
        tn_log('free_material_mail_fail', $slug . ' ' . tn_free_substr($e->getMessage(), 0, 120));
    }
    tn_free_json(500, ['ok' => false, 'error' => $mailError]);
}

tn_free_json(200, [
    'ok'    => true,
    'sent'  => true,
    'email' => $email,
    'title' => $item['title'],
]);
