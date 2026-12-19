<?php
// Страница возврата с ЮKassa. Статус заказа проверяется на сервере по публичному токену.
declare(strict_types=1);
require __DIR__ . '/../../api/_guides.php';

$token = (string)($_GET['o'] ?? '');
$order = preg_match('/^[a-f0-9]{32}$/', $token) ? tn_order_by_token($token) : null;

// Если вебхук еще не дошел, пробуем синхронизировать статус с ЮKassa напрямую
if ($order && in_array($order['status'], ['new', 'pending'], true) && !empty($order['provider_payment_id'])) {
    try {
        [$http, $p] = tn_yk_request('GET', '/payments/' . rawurlencode((string)$order['provider_payment_id']));
        if ($http === 200 && is_array($p)) {
            tn_sync_payment($p);
            $order = tn_order_by_token($token);
        }
    } catch (Throwable $e) {
        // ничего страшного — вебхук и reconcile дотянут
    }
}

$status = (string)($order['status'] ?? 'unknown');
$contact = (string)(tn_config()['guides_contact_email'] ?? 'info@terranov.ru');

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Статус заказа — Terra Nova</title>
<meta name="robots" content="noindex, nofollow">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Literata:opsz,wght@7..72,400;7..72,600&display=swap" rel="stylesheet">
<link rel="icon" href="/favicon.svg?v=20260928" type="image/svg+xml">
<link rel="stylesheet" href="/assets/css/style.css?v=20260926a">
<?php if ($status === 'pending' || $status === 'new'): ?>
<meta http-equiv="refresh" content="5">
<?php endif; ?>
</head>
<body>
<header class="header">
  <div class="header__in">
    <a class="logo" href="/" aria-label="Terra Nova, на главную">
      <span class="logo__word">TERRA NOVA</span>
      <span class="logo__sub">земельный капитал</span>
    </a>
    <a class="btn btn--outline btn--sm" style="margin-left:auto" href="/materials/">К материалам</a>
  </div>
</header>

<main class="section">
  <div class="wrap">
    <div class="measure">
    <?php if ($status === 'paid'): ?>
      <p class="eyebrow">Оплата прошла</p>
      <h1>Спасибо, материалы уже летят на почту</h1>
      <p class="lead" style="margin-top:24px">
        Заказ № <?= (int)$order['id'] ?> — «<?= tn_h((string)$order['guide_title']) ?>».
        Ссылка на скачивание отправлена на <strong><?= tn_h((string)$order['email']) ?></strong>.
      </p>
      <p style="margin-top:16px">Кассовый чек придет отдельным письмом от ЮKassa. Если письма нет 10 минут, загляните в папку «Спам».</p>
      <p style="margin-top:32px"><a class="btn btn--primary" href="/materials/">Вернуться к материалам</a></p>
    <?php elseif ($status === 'pending' || $status === 'new'): ?>
      <p class="eyebrow">Проверяем оплату</p>
      <h1>Ждем подтверждение от банка</h1>
      <p class="lead" style="margin-top:24px">Обычно это занимает несколько секунд. Страница обновится сама.</p>
    <?php elseif ($status === 'failed'): ?>
      <p class="eyebrow">Оплата не прошла</p>
      <h1>Платеж не прошел</h1>
      <p class="lead" style="margin-top:24px">Деньги не списаны. Можно попробовать еще раз, другой картой или через СБП.</p>
      <p style="margin-top:32px"><a class="btn btn--primary" href="/materials/?g=<?= tn_h((string)$order['guide_code']) ?>#buy">Попробовать снова</a></p>
    <?php elseif ($status === 'refunded'): ?>
      <p class="eyebrow">Возврат</p>
      <h1>Деньги по этому заказу возвращены</h1>
    <?php else: ?>
      <p class="eyebrow">Заказ</p>
      <h1>Не нашла такой заказ</h1>
      <p class="lead" style="margin-top:24px">Если вы оплатили материалы, а письма нет, напишите мне, разберусь.</p>
    <?php endif; ?>
      <p class="muted" style="margin-top:24px">Вопросы по заказу: <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a> или <a href="https://t.me/Grosheva_OlgaN" target="_blank" rel="noopener">Telegram</a>.</p>
    </div>
  </div>
</main>

<footer class="footer">
  <div class="wrap">
    <div class="footer__legal" style="margin-top:0;border-top:0;padding-top:0">
      <p>ИП Грошева Ольга Николаевна, ОГРНИП 326784700130136, ИНН 371501385780, г. Санкт-Петербург</p>
      <p style="display:flex;flex-wrap:wrap;gap:16px"><a href="/oferta/">Оферта</a> <a href="/privacy/">Политика конфиденциальности</a> <a href="/soglasie/">Согласие на обработку данных</a> <a href="/">На главную</a></p>
    </div>
  </div>
</footer>
</body>
</html>
