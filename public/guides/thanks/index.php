<?php
// Возврат с оплаты. Возврат на эту страницу оплату НЕ подтверждает:
// статус берется из базы, а его меняет только вебхук или сверка.
declare(strict_types=1);
require __DIR__ . '/../../api/_guides.php';

$order = null;
try { $order = tn_order_by_public((string)($_GET['o'] ?? '')); } catch (Throwable $e) { $order = null; }
$status = $order['status'] ?? 'unknown';
$contact = (string)(tn_config()['guides_contact_email'] ?? 'privacy@terranov.ru');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Оплата гайда — Terra Nova</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Literata:opsz,wght@7..72,400;7..72,600&display=swap" rel="stylesheet">
<link rel="icon" href="/favicon.svg?v=20260928" type="image/svg+xml">
<link rel="icon" href="/favicon.ico?v=20260928" sizes="any">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260928">
<link rel="stylesheet" href="/assets/css/style.css?v=20260926a">
<meta name="robots" content="noindex, nofollow">
<?php if ($status === 'pending' || $status === 'new'): ?><meta http-equiv="refresh" content="7"><?php endif; ?>
</head>
<body>
<script>document.documentElement.className+=" js";<\/script>

<header class="header">
  <div class="header__in">
    <a class="logo" href="/" aria-label="Terra Nova, на главную">
      <span class="logo__word">TERRA NOVA</span>
      <span class="logo__sub">земельный капитал</span>
    </a>
    <a class="btn btn--secondary btn--sm" style="margin-left:auto" href="/">На главную</a>
  </div>
</header>

<main class="section">
  <div class="wrap">
    <div class="measure">
    <?php if ($status === 'paid'): ?>
      <p class="eyebrow">Оплата прошла</p>
      <h1>Спасибо! Гайд уже летит к вам на почту</h1>
      <p class="lead" style="margin-top:24px">Заказ № <?= (int)$order['id'] ?>. Письмо со ссылкой на скачивание придет в течение нескольких минут, чек пришлет ЮKassa отдельным письмом. Если письма нет, загляните в «Спам».</p>
    <?php elseif ($status === 'pending' || $status === 'new'): ?>
      <p class="eyebrow">Проверяем оплату</p>
      <h1>Секунду, жду подтверждения от банка</h1>
      <p class="lead" style="margin-top:24px">Обычно это занимает меньше минуты, страница обновится сама. Как только оплата подтвердится, ссылка на гайд и чек придут на почту. Эту страницу можно закрыть, письмо все равно придет.</p>
    <?php elseif ($status === 'failed'): ?>
      <p class="eyebrow">Оплата не прошла</p>
      <h1>Платеж не прошел</h1>
      <p class="lead" style="margin-top:24px">Деньги не списаны. Можно попробовать еще раз, другой картой или через СБП.</p>
      <p style="margin-top:32px"><a class="btn btn--primary" href="/guides/?g=<?= tn_h((string)$order['guide_code']) ?>#buy">Попробовать снова</a></p>
    <?php elseif ($status === 'refunded'): ?>
      <p class="eyebrow">Возврат</p>
      <h1>Деньги по этому заказу возвращены</h1>
    <?php else: ?>
      <p class="eyebrow">Заказ</p>
      <h1>Не нашла такой заказ</h1>
      <p class="lead" style="margin-top:24px">Если вы оплатили гайд, а письма нет, напишите мне, разберусь.</p>
    <?php endif; ?>
      <p class="muted" style="margin-top:24px">Вопросы по заказу: <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a> или <a href="https://t.me/Grosheva_OlgaN" target="_blank" rel="noopener">Telegram</a>.</p>
    </div>
  </div>
</main>

<footer class="footer">
  <div class="wrap">
    <div class="footer__legal" style="margin-top:0;border-top:0;padding-top:0">
      <p>ИП Грошева Ольга Николаевна · ОГРНИП 326784700130136 · ИНН 371501385780 · г. Санкт-Петербург</p>
      <p><a href="/oferta/">Оферта</a> · <a href="/privacy/">Политика конфиденциальности</a> · <a href="/soglasie/">Согласие на обработку данных</a> · <a href="/">На главную</a></p>
    </div>
  </div>
</footer>
</body>
</html>
