<?php
// Витрина платных гайдов. Каталог: /data/guides.json. Оплата: /api/payment-create.php.
declare(strict_types=1);
require __DIR__ . '/../api/_guides.php';

$csrf = tn_csrf_token();
$cfg = tn_config();
$days = max(1, (int)($cfg['download_ttl_days'] ?? 7));
$max = max(1, (int)($cfg['download_max'] ?? 5));

$guides = [];
foreach (tn_guides_catalog() as $code => $g) {
    if (empty($g['active'])) continue;
    $g['_buyable'] = tn_guide_for_sale((string)$code) !== null;
    $guides[$code] = $g;
}
$selected = (string)($_GET['g'] ?? '');
if (!isset($guides[$selected])) $selected = (string)(array_key_first(array_filter($guides, fn($g) => $g['_buyable'])) ?? '');

$errors = [
    'session'    => 'Страница устарела. Обновите ее и попробуйте еще раз.',
    'too_many'   => 'Слишком много попыток подряд. Подождите минуту.',
    'no_guide'   => 'Этот гайд сейчас нельзя купить. Выберите другой.',
    'email'      => 'Проверьте e-mail: на него придут гайд и чек.',
    'no_consent' => 'Без согласия на обработку данных я не смогу отправить гайд и чек.',
    'db'         => 'Не получилось оформить заказ. Попробуйте еще раз или напишите мне в Telegram.',
    'pay'        => 'Платежная система не ответила. Деньги не списаны, попробуйте еще раз чуть позже.',
];
$err = $errors[(string)($_GET['err'] ?? '')] ?? '';
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Гайды — Terra Nova</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Literata:opsz,wght@7..72,400;7..72,600&display=swap" rel="stylesheet">
<link rel="icon" href="/favicon.svg?v=20260928" type="image/svg+xml">
<link rel="icon" href="/favicon.ico?v=20260928" sizes="any">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260928">
<link rel="stylesheet" href="/assets/css/style.css?v=20260926a">
<meta name="description" content="Платные гайды Terra Nova о получении и проверке земли. Оплата картой, гайд сразу на почту.">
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

<main>
<section class="section">
  <div class="wrap">
    <div class="shead">
      <p class="eyebrow">Гайды</p>
      <h1>Разобрала по шагам то, что знаю сама</h1>
      <p class="lead">Платите картой, и гайд сразу приходит на почту. Ссылка работает <?= $days ?> дней, скачать можно до <?= $max ?> раз.</p>
    </div>

    <?php if (!$guides): ?>
      <p class="lead">Гайды скоро появятся.</p>
    <?php else: ?>
    <div class="cards">
      <?php foreach ($guides as $code => $g): ?>
      <article class="card" id="g-<?= tn_h((string)$code) ?>">
        <?php if (!empty($g['kicker'])): ?><p class="card__kicker"><?= tn_h((string)$g['kicker']) ?></p><?php endif; ?>
        <h3 class="card__title"><?= tn_h((string)$g['title']) ?></h3>
        <p class="card__desc"><?= tn_h((string)($g['description'] ?? '')) ?></p>
        <?php if (!empty($g['inside']) && is_array($g['inside'])): ?>
        <ul class="card__list">
          <?php foreach ($g['inside'] as $li): ?><li><?= tn_h((string)$li) ?></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <p class="muted">Формат: <?= tn_h((string)($g['format'] ?? 'PDF')) ?><?= !empty($g['pages']) ? ', ' . (int)$g['pages'] . ' стр.' : '' ?>. Приходит ссылкой на e-mail сразу после оплаты.</p>
        <div class="card__foot">
          <span class="card__price"><?= tn_h(tn_rub((int)($g['price_rub'] ?? 0))) ?></span>
          <?php if ($g['_buyable']): ?>
            <a class="btn btn--primary btn--sm" href="?g=<?= tn_h((string)$code) ?>#buy">Купить</a>
          <?php else: ?>
            <span class="muted">Скоро в продаже</span>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($selected !== ''): ?>
<section class="section section--surface" id="buy">
  <div class="wrap">
    <div class="shead">
      <p class="eyebrow">Оформление</p>
      <h2>Покупка гайда</h2>
    </div>

    <?php if ($err !== ''): ?>
      <p class="callout" role="alert" style="margin-bottom:24px"><?= tn_h($err) ?></p>
    <?php endif; ?>

    <form class="form" method="post" action="/api/payment-create.php">
      <input type="hidden" name="csrf" value="<?= tn_h($csrf) ?>">
      <div style="position:absolute;left:-10000px" aria-hidden="true">
        <label>Не заполняйте это поле <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
      </div>

      <fieldset class="field field--group">
        <legend>Какой гайд</legend>
        <div class="checks">
          <?php foreach ($guides as $code => $g): if (!$g['_buyable']) continue; ?>
          <label class="check">
            <input type="radio" name="guide" value="<?= tn_h((string)$code) ?>" <?= $code === $selected ? 'checked' : '' ?> required>
            <span><?= tn_h((string)$g['title']) ?> — <b><?= tn_h(tn_rub((int)$g['price_rub'])) ?></b></span>
          </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <div class="form__row">
        <div class="field">
          <label for="b-email">E-mail <span class="req">обязательно</span></label>
          <input id="b-email" name="email" type="email" autocomplete="email" placeholder="you@example.ru" required maxlength="254">
        </div>
        <div class="field">
          <label for="b-name">Как к вам обращаться</label>
          <input id="b-name" name="name" type="text" autocomplete="name" maxlength="100">
        </div>
      </div>
      <p class="form__hint">На этот адрес придут ссылка на гайд и кассовый чек.</p>

      <div class="callout">
        <p><b>Что вы получаете.</b> Гайд в формате PDF для личного использования. Сразу после оплаты на e-mail придет личная ссылка: она работает <?= $days ?> дней, скачать можно до <?= $max ?> раз. Если письма нет дольше часа, проверьте «Спам» или напишите мне.</p>
        <p><b>Цена</b> указана в рублях, НДС не облагается. Чек по 54-ФЗ придет на почту от ЮKassa.</p>
        <p><b>Возврат.</b> В течение 7 дней с оплаты верну деньги по письму, если файл еще не скачивали. После скачивания гайд считается переданным, возврата за него нет. Если файл не открывается или ссылка не работает, заменю его или верну деньги. Подробно в <a href="/oferta/">оферте</a>.</p>
      </div>

      <label class="consent">
        <input type="checkbox" name="consent_pd" value="1" required>
        <span>Я даю <a href="/soglasie/">согласие на обработку персональных данных</a> и ознакомлен(а) с <a href="/privacy/">политикой обработки персональных данных</a> <span class="req">обязательно</span></span>
      </label>

      <div class="form__actions">
        <button class="btn btn--primary" type="submit">Оплатить</button>
        <p class="form__note">Нажимая «Оплатить», вы принимаете условия <a href="/oferta/">публичной оферты</a>. Оплата проходит на странице ЮKassa, данные карты на этот сайт не попадают.</p>
      </div>
    </form>

    <p class="muted" style="margin-top:24px">Продавец: ИП Грошева Ольга Николаевна, ИНН 371501385780, ОГРНИП 326784700130136. Вопросы по заказу: <a href="mailto:<?= tn_h((string)($cfg['guides_contact_email'] ?? 'privacy@terranov.ru')) ?>"><?= tn_h((string)($cfg['guides_contact_email'] ?? 'privacy@terranov.ru')) ?></a>.</p>
  </div>
</section>
<?php endif; ?>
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
