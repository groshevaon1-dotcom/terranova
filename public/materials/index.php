<?php
// Витрина цифровых материалов Terra Nova. Каталог: /data/guides.json. Оплата: /api/payment-create.php.
declare(strict_types=1);
require __DIR__ . '/../api/_guides.php';

$csrf = tn_csrf_token();
$cfg = tn_config();
$days = max(1, (int)($cfg['download_ttl_days'] ?? 7));
$max = max(1, (int)($cfg['download_max'] ?? 5));
$contact = (string)($cfg['guides_contact_email'] ?? 'info@terranov.ru');

// Продажи: false = витрина без оплаты ("Скоро в продаже"), true = кнопки и форма оплаты.
$sales_open = false;
$free_open = true;

function tn_cta(bool $open, string $code, string $label, string $class): string {
    if ($open) {
        return '<button class="' . tn_h($class) . '" type="button" data-buy="' . tn_h($code) . '">' . tn_h($label) . '</button>';
    }
    return '<span class="mat-soon-badge" aria-disabled="true">Скоро в продаже</span>';
}

$catalog = [];
foreach (tn_guides_catalog() as $code => $g) {
    if (empty($g['active'])) continue;
    $g['_buyable'] = tn_guide_for_sale((string)$code) !== null;
    $catalog[$code] = $g;
}

$selected = (string)($_GET['g'] ?? '');
if (!isset($catalog[$selected]) || !$catalog[$selected]['_buyable']) {
    $selected = isset($catalog['full-system']) ? 'full-system' : (string)(array_key_first($catalog) ?? '');
}
$selectedItem = $catalog[$selected] ?? null;

$errors = [
    'session'    => 'Страница устарела. Обновите ее и попробуйте еще раз.',
    'too_many'   => 'Слишком много попыток подряд. Подождите минуту.',
    'no_guide'   => 'Эту позицию сейчас нельзя оплатить. Выберите другую.',
    'email'      => 'Проверьте e-mail: на него придут ссылка на материалы и чек.',
    'no_consent' => 'Без согласия на обработку данных я не смогу отправить материалы и чек.',
    'db'         => 'Не получилось оформить заказ. Попробуйте еще раз или напишите на info@terranov.ru.',
    'pay'        => 'Платежная система не ответила. Деньги не списаны, попробуйте еще раз чуть позже.',
];
$err = $errors[(string)($_GET['err'] ?? '')] ?? '';

$jsCatalog = [];
foreach ($catalog as $code => $g) {
    $jsCatalog[$code] = [
        'code' => $code,
        'title' => (string)($g['title'] ?? ''),
        'format' => (string)($g['format'] ?? ''),
        'price' => $sales_open ? (int)($g['price_rub'] ?? 0) : 0,
        'price_fmt' => $sales_open ? tn_rub((int)($g['price_rub'] ?? 0)) : '',
        'old_fmt' => ($sales_open && !empty($g['old_price_rub'])) ? tn_rub((int)$g['old_price_rub']) : '',
    ];
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Рабочие материалы Terra Nova, пособия, схема и инструменты по земле</title>
<meta name="description" content="Готовые материалы для самостоятельной работы с землей: полная схема стратегий, подробные пособия, шаблоны документов, карта проверки участка и калькулятор предельной цены.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Literata:opsz,wght@7..72,400;7..72,600&display=swap" rel="stylesheet">
<link rel="icon" href="/favicon.svg?v=20260928" type="image/svg+xml">
<link rel="icon" href="/favicon.ico?v=20260928" sizes="any">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260928">
<link rel="stylesheet" href="/assets/css/style.css?v=20261219b">
<style>
/* ===== Витрина материалов Terra Nova (Светлая Дизайн-система v3) ===== */
[id]{ scroll-margin-top:96px; }

.nav a.nav__materials{
  display:inline-flex; align-items:center; gap:6px;
  padding:6px 12px; border:1px solid #B2622D; border-radius:999px;
  background:#F4EAE1; color:#9B5020; font-weight:600;
}
.nav a.nav__materials:hover,
.nav a.nav__materials.is-active{ background:#B2622D; color:#FFFFFF; }
.nav__count{
  display:inline-flex; align-items:center; justify-content:center;
  min-width:18px; height:18px; padding:0 5px; border-radius:999px;
  background:#B2622D; color:#FFFFFF; font-size:11px; font-weight:600; line-height:1;
}
.nav a.nav__materials:hover .nav__count,
.nav a.nav__materials.is-active .nav__count{ background:#FFFFFF; color:#B2622D; }
@media (max-width:1023px){
  .nav.is-open a.nav__materials{ width:auto; margin:8px 0; padding:10px 16px; border-bottom:1px solid #B2622D; }
}

/* Hero */
.mat-hero{ background:#F4F1EA; color:#1E3D2B; padding:52px 0 60px; }
.mat-hero__eyebrow{
  font-size:12px; font-weight:600; letter-spacing:.16em;
  text-transform:uppercase; color:#8C5225; margin:0 0 12px;
}
.mat-hero h1{ color:#1E3D2B; font-size:clamp(34px, 4.6vw, 54px); line-height:1.06; max-width:18ch; }
.mat-hero__sub{ font-size:clamp(18px, 1.8vw, 22px); line-height:1.45; color:#4A554A; max-width:56ch; margin:16px 0 0; }
.mat-soon{ display:inline-flex; align-items:center; gap:10px; margin:14px 0 0; padding:8px 16px; border:1px solid #1E3D2B; border-radius:999px; background:#E8EFE6; color:#1E3D2B; font-weight:600; font-size:15px; }
.mat-soon__dot{ width:8px; height:8px; border-radius:50%; background:#B2622D; flex:0 0 auto; }
.mat-soon-badge{ display:inline-flex; align-items:center; justify-content:center; padding:10px 18px; border:1px dashed #9AA79A; border-radius:999px; background:#F4F1EA; color:#4A554A; font-weight:600; font-size:14px; cursor:default; user-select:none; }
.mat-soon-card{ display:flex; flex-direction:column; align-items:flex-start; gap:14px; }
.mat-soon-card .mat-soon{ margin:0; }
.mat-soon-card h3{ margin:0; color:#1E3D2B; }
.mat-soon-card p{ margin:0; line-height:1.5; }
.mat-promo{
  display:inline-flex; align-items:center; gap:12px; margin:22px 0 0;
  padding:10px 18px 10px 10px; background:#F4EAE1; border:1px solid #E2C4A8;
  border-radius:999px; font-size:15px; line-height:1.4; color:#6E3A17; max-width:100%;
}
.mat-promo__tag{
  flex:0 0 auto; padding:4px 10px; border-radius:999px;
  background:#B2622D; color:#FFFFFF; font-weight:600; font-size:13px;
}
.mat-preamble{ margin-top:28px; }
.mat-preamble__lead{ font-size:17px; line-height:1.6; color:#333A31; max-width:72ch; margin:0 0 20px; }
.mat-pillars{ display:grid; grid-template-columns:repeat(3, 1fr); gap:18px; }
.mat-pillar{
  background:#FFFFFF; border:1px solid #D8DDD4; border-radius:14px;
  padding:20px 22px; box-shadow:0 3px 14px rgba(24,40,28,.05);
}
.mat-pillar__num{
  display:inline-block; font-family:var(--font-display);
  font-size:13px; font-weight:600; color:#B2622D; letter-spacing:.08em; margin-bottom:6px;
}
.mat-pillar h2{ font-family:var(--font-display); font-size:19px; line-height:1.25; color:#1E3D2B; margin:0 0 8px; }
.mat-pillar p{ font-size:14.5px; line-height:1.55; color:#4A554A; margin:0; }

/* Интерактивные маршруты «С чего начать» */
.mat-routes{ margin-top:28px; }
.mat-routes__label{
  font-size:12px; font-weight:600; letter-spacing:.14em;
  text-transform:uppercase; color:#2C5439; margin:0 0 12px;
}
.mat-routes__grid{ display:grid; grid-template-columns:repeat(4, 1fr); gap:12px; }
.mat-route{
  display:flex; flex-direction:column; justify-content:space-between; gap:10px;
  padding:15px 16px; border-radius:12px; background:#EEF3F5; border:1px solid #D4DFE4;
  color:#1E3D2B; text-decoration:none;
  transition:transform .18s ease, border-color .18s ease, background .18s ease, box-shadow .18s ease;
}
.mat-route:hover{
  transform:translateY(-2px); background:#FFFFFF; border-color:#B2622D;
  box-shadow:0 8px 20px rgba(24,40,28,.08); color:#1E3D2B;
}
.mat-route__q{ font-size:13.5px; color:#4A554A; line-height:1.4; }
.mat-route__a{
  display:flex; align-items:center; justify-content:space-between; gap:8px;
  font-size:14.5px; font-weight:600; color:#1E3D2B; line-height:1.35;
}
.mat-route__arrow{ color:#B2622D; font-weight:600; flex:0 0 auto; transition:transform .18s ease; }
.mat-route:hover .mat-route__arrow{ transform:translateX(3px); }

/* Подсветка карточки после перехода из «С чего начать» */
@keyframes matPulse{
  0%{ box-shadow:0 0 0 0 rgba(178,98,45,.45); border-color:#B2622D; }
  70%{ box-shadow:0 0 0 10px rgba(178,98,45,0); border-color:#B2622D; }
  100%{ box-shadow:0 3px 14px rgba(24,40,28,.06); }
}
.is-highlighted{ animation:matPulse 1.8s ease-out 1; border-color:#B2622D !important; }

/* Комплекты */
.mat-bundles{ padding:64px 0; background:#FFFFFF; border-top:1px solid #E4E1D8; border-bottom:1px solid #E4E1D8; }
.mat-sec-head{ margin-bottom:32px; }
.mat-sec-head h2{ margin-top:6px; color:#1E3D2B; }
.mat-bundle-grid{ display:grid; grid-template-columns:1.12fr .88fr; gap:24px; align-items:stretch; }
.mat-bundle{
  position:relative; display:flex; flex-direction:column;
  background:#F7F5F0; border:1px solid #D8DDD4; border-radius:var(--radius-md);
  padding:30px; box-shadow:0 3px 14px rgba(24,40,28,.05);
}
.mat-bundle--featured{ background:#FFFFFF; border:2px solid #1E3D2B; }
.mat-bundle__top{ display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
.mat-badge{ display:inline-flex; align-items:center; padding:5px 12px; border-radius:999px; font-size:12.5px; font-weight:600; letter-spacing:.03em; }
.mat-badge--brass{ background:#B2622D; color:#FFFFFF; }
.mat-badge--pine{ background:#DCE9D5; color:#1E3D2B; }
.mat-format{ font-size:13px; color:#5C6659; font-weight:500; }
.mat-bundle h3{ font-size:clamp(22px, 2.2vw, 27px); line-height:1.18; margin:0 0 12px; color:#1E3D2B; }
.mat-bundle__desc{ font-size:15.5px; color:#4A554A; margin:0 0 18px; }
.mat-checklist{ list-style:none; margin:0 0 24px; padding:0; display:grid; gap:10px; }
.mat-checklist li{ position:relative; padding-left:20px; font-size:14.5px; line-height:1.5; color:#1B221C; }
.mat-checklist li::before{ content:""; position:absolute; left:0; top:8px; width:7px; height:7px; border-radius:50%; background:#B2622D; }
.mat-bundle__foot{
  margin-top:auto; padding-top:18px; border-top:1px solid #E4E1D8;
  display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;
}
.mat-price-group{ display:inline-flex; align-items:baseline; gap:10px; flex-wrap:wrap; }
.mat-price{ font-family:var(--font-display); font-size:30px; font-weight:600; color:#1E3D2B; line-height:1; }
.mat-old-price{ font-size:16px; color:#7A8277; text-decoration:line-through; }
.mat-disc{
  display:inline-block; padding:2px 8px; border-radius:999px;
  background:#F4EAE1; border:1px solid #E2C4A8; color:#9B5020;
  font-size:12px; font-weight:600; align-self:center;
}
.mat-sep-note{ flex-basis:100%; margin:-6px 0 0; font-size:13px; color:#7A8277; }

/* Каталог 8 материалов */
.mat-catalog{ background:#F4F1EA; color:#1E3D2B; padding:68px 0; }
.mat-catalog h2{ color:#1E3D2B; }
.mat-catalog__hint{ font-size:14.5px; color:#5C6659; margin:8px 0 0; }
.mat-cat-label{
  display:flex; align-items:center; gap:16px; margin:40px 0 22px;
  font-size:13px; font-weight:600; letter-spacing:.18em; text-transform:uppercase; color:#8C5225;
}
.mat-cat-label::after{ content:""; flex:1; height:1px; background:#D8DDD4; }

/* Кнопка-зум на превью */
.mat-zoom-btn{
  position:relative; display:block; width:100%; padding:0; border:0;
  background:transparent; cursor:zoom-in; text-align:left;
}
.mat-zoom-pill{
  position:absolute; right:10px; bottom:10px; z-index:2;
  display:inline-flex; align-items:center; gap:5px;
  padding:5px 10px; border-radius:999px;
  background:rgba(30,61,43,.86); color:#FFFFFF;
  font-family:var(--font-body); font-size:12px; font-weight:500; line-height:1;
  transition:background .15s ease, transform .15s ease;
}
.mat-zoom-btn:hover .mat-zoom-pill{ background:#B2622D; transform:scale(1.03); }
.mat-zoom-btn:focus-visible{ outline:2px solid #B2622D; outline-offset:4px; border-radius:8px; }

.mat-scheme-card{
  display:grid; grid-template-columns:1.05fr .95fr; gap:36px; align-items:center;
  padding:32px; border-radius:var(--radius-md); background:#FFFFFF;
  border:1px solid #D8DDD4; box-shadow:0 3px 14px rgba(24,40,28,.06);
}
.mat-doc-preview{ background:#EBF0EC; border-radius:12px; padding:22px; }
.mat-doc-preview img{
  width:100%; height:auto; border-radius:4px; background:#FBFAF6; padding:6px;
  box-shadow:0 12px 26px rgba(24,40,28,.18); transition:transform .2s ease;
}
.mat-zoom-btn:hover .mat-doc-preview img{ transform:scale(1.015); }
.mat-scheme-info h3{ color:#1E3D2B; font-size:clamp(24px, 2.5vw, 32px); line-height:1.15; margin:0 0 10px; }
.mat-scheme-info__sub{ color:#8C5225; font-size:15px; margin:0 0 14px; font-weight:500; }
.mat-scheme-info p{ color:#333A31; font-size:15.5px; line-height:1.58; }
.mat-dark-list{ list-style:none; margin:14px 0 22px; padding:0; display:grid; gap:8px; }
.mat-dark-list li{ position:relative; padding-left:16px; font-size:14px; line-height:1.48; color:#333A31; }
.mat-dark-list li::before{ content:""; position:absolute; left:0; top:8px; width:5px; height:5px; border-radius:50%; background:#B2622D; }
.mat-card-foot-dark{
  display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;
  padding-top:16px; border-top:1px solid #E4E1D8;
}
.mat-price-light{ font-family:var(--font-display); font-size:26px; font-weight:600; color:#1E3D2B; }

/* Пособия 2x2 */
.mat-manuals-grid{ display:grid; grid-template-columns:repeat(2, 1fr); gap:24px; }
.mat-manual-card{
  display:flex; flex-direction:column; background:#FFFFFF;
  border:1px solid #D8DDD4; border-radius:var(--radius-md); padding:26px;
  box-shadow:0 3px 14px rgba(24,40,28,.06);
}
.mat-manual-card__head{ display:grid; grid-template-columns:160px 1fr; gap:22px; align-items:start; margin-bottom:14px; }
.mat-sheet{ background:#F1F4F1; border-radius:10px; padding:12px; }
.mat-sheet img{
  width:100%; height:auto; border-radius:3px; background:#FBFAF6; padding:2px;
  border:1px solid #D8DDD4; box-shadow:0 8px 18px rgba(24,40,28,.16); transition:transform .2s ease;
}
.mat-zoom-btn:hover .mat-sheet img{ transform:scale(1.02); }
.mat-manual-card__meta{ font-size:13px; color:#8C5225; margin:0 0 6px; font-weight:500; }
.mat-manual-card h3{ color:#1E3D2B; font-size:21px; line-height:1.22; margin:0 0 10px; }
.mat-manual-card__desc{ font-size:14.5px; line-height:1.52; color:#333A31; margin:0; }
.mat-manual-card__foot{
  margin-top:auto; padding-top:16px; border-top:1px solid #E4E1D8;
  display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap;
}

/* Рабочие инструменты (3) */
.mat-tools-grid{ display:grid; grid-template-columns:repeat(2, 1fr); gap:20px; }
.mat-free-card{
  background:#FFFFFF; border:1.5px solid rgba(30,61,43,.22); border-radius:16px;
  padding:24px 26px; display:grid; grid-template-columns:116px 1fr; gap:24px; align-items:center;
  box-shadow:0 8px 28px rgba(30,61,43,.06);
}
.mat-free-card__thumb img{
  width:116px; height:auto; display:block; border-radius:6px;
  border:1px solid rgba(30,61,43,.14); box-shadow:0 6px 18px rgba(30,61,43,.10);
}
.mat-free-card__badge{
  display:inline-flex; align-items:center; padding:4px 11px; border-radius:999px;
  background:rgba(30,61,43,.10); color:#1E3D2B; font-size:11px; font-weight:700;
  letter-spacing:.08em; text-transform:uppercase; margin-bottom:10px;
}
.mat-free-card h3{ color:#1E3D2B; font-size:21px; line-height:1.25; margin:0 0 8px; }
.mat-free-card p{ font-size:14.5px; line-height:1.55; color:#4A554A; margin:0 0 12px; max-width:64ch; }
.mat-free-card__foot{ display:flex; flex-wrap:wrap; align-items:center; gap:12px; }
.mat-tool-card{
  display:grid; grid-template-columns:96px 1fr; gap:16px; align-items:start;
  background:#FFFFFF; border:1px solid #D8DDD4; border-radius:14px; padding:18px;
  box-shadow:0 3px 14px rgba(24,40,28,.05);
}
.mat-tool-card__thumb img{
  width:96px; height:auto; border-radius:3px; background:#FBFAF6; padding:2px;
  border:1px solid #D8DDD4; box-shadow:0 6px 14px rgba(24,40,28,.15);
}
.mat-tool-card h3{ color:#1E3D2B; font-size:17px; line-height:1.25; margin:0 0 6px; }
.mat-tool-card p{ font-size:13.5px; line-height:1.5; color:#4A554A; margin:0 0 8px; }
.mat-tool-card__note{ font-size:12.5px; color:#8C5225; margin:0 0 8px; font-weight:500; }
.mat-tool-card__link{
  display:inline-block; font-size:13.5px; font-weight:600; color:#B2622D;
  text-decoration:underline; text-underline-offset:3px; background:none; border:0; padding:0;
  cursor:pointer; font-family:var(--font-body);
}
.mat-tool-card__link:hover{ color:#8C491A; }

/* FAQ перед оплатой */
.mat-faq{ padding:60px 0; background:#F7F5F0; border-top:1px solid #E4E1D8; border-bottom:1px solid #E4E1D8; }
.mat-faq__list{ display:grid; gap:12px; max-width:860px; }
.mat-faq__item{
  background:#FFFFFF; border:1px solid #D8DDD4; border-radius:12px; overflow:hidden;
}
.mat-faq__item summary{
  list-style:none; cursor:pointer; padding:18px 22px;
  display:flex; align-items:center; justify-content:space-between; gap:16px;
  font-family:var(--font-display); font-size:18px; line-height:1.3; color:#1E3D2B;
}
.mat-faq__item summary::-webkit-details-marker{ display:none; }
.mat-faq__item summary::after{
  content:"+"; flex:0 0 auto; width:26px; height:26px; border-radius:50%;
  background:#F4EAE1; color:#9B5020; display:inline-flex; align-items:center; justify-content:center;
  font-family:var(--font-body); font-size:18px; font-weight:500; transition:transform .18s ease, background .18s ease;
}
.mat-faq__item[open] summary::after{ content:"−"; background:#B2622D; color:#FFFFFF; }
.mat-faq__body{ padding:0 22px 18px; font-size:15px; line-height:1.6; color:#333A31; }

/* Форма оплаты */
.mat-buy{ padding:68px 0; background:#FFFFFF; }
.mat-buy-grid{ display:grid; grid-template-columns:1.15fr .85fr; gap:32px; align-items:start; }
.mat-buy-card{
  background:#FBFAF6; border:1px solid #D8DDD4; border-radius:var(--radius-md);
  padding:32px; box-shadow:0 3px 14px rgba(24,40,28,.06);
}
.mat-selected-box{
  background:#EEF4EB; border:1px solid #C5D7BE; border-radius:12px;
  padding:18px 20px; margin-bottom:20px;
}
.mat-selected-box__kicker{
  font-size:12px; font-weight:600; letter-spacing:.12em; text-transform:uppercase; color:#2C5439; margin:0 0 6px;
}
.mat-selected-box__row{ display:flex; justify-content:space-between; align-items:baseline; gap:16px; flex-wrap:wrap; }
.mat-selected-box__title{ font-family:var(--font-display); font-size:20px; color:#1E3D2B; margin:0; }
.mat-selected-box__prices{ display:inline-flex; align-items:baseline; gap:8px; flex-wrap:wrap; }
.mat-selected-box__price{ font-family:var(--font-display); font-size:22px; font-weight:600; color:#1E3D2B; white-space:nowrap; }
.mat-selected-box__fmt{ font-size:13.5px; color:#2C5439; margin:6px 0 0; }
.mat-field{ margin-bottom:18px; }
.mat-field label{ display:block; font-size:14px; font-weight:600; color:#1B221C; margin-bottom:6px; }
.mat-field select,
.mat-field input[type="email"],
.mat-field input[type="text"]{
  width:100%; font-family:var(--font-body); font-size:16px; color:#1B221C;
  background:#FFFFFF; border:1px solid #D2D6C9; border-radius:10px; padding:13px 14px;
  transition:border-color .15s ease;
}
.mat-field select:focus,
.mat-field input:focus{ border-color:#1E3D2B; outline:2px solid rgba(30,61,43,.16); }
.mat-err{
  background:#FCECE8; border:1px solid #E3B3A8; color:#7A2416;
  border-radius:10px; padding:14px 16px; font-size:14.5px; margin-bottom:20px;
}
.mat-consent{
  display:flex; align-items:flex-start; gap:10px; font-size:13.5px;
  line-height:1.5; color:#5C6659; margin:18px 0 22px; cursor:pointer;
}
.mat-consent input{ margin-top:3px; flex:0 0 auto; width:18px; height:18px; accent-color:#1E3D2B; }
.mat-submit{ width:100%; justify-content:center; padding:16px 24px; font-size:17px; }
.mat-submit[disabled]{ opacity:.7; cursor:wait; }

.mat-aside-stack{ display:grid; gap:18px; }
.mat-author-card{
  display:grid; grid-template-columns:64px 1fr; gap:16px; align-items:center;
  background:#F7F5F0; border:1px solid #D8DDD4; border-radius:var(--radius-md); padding:20px 22px;
}
.mat-author-card img{ width:64px; height:64px; border-radius:50%; object-fit:cover; border:2px solid #FFFFFF; box-shadow:0 3px 10px rgba(24,40,28,.12); }
.mat-author-card strong{ display:block; font-family:var(--font-display); font-size:17px; color:#1E3D2B; margin-bottom:4px; }
.mat-author-card p{ font-size:13.5px; line-height:1.5; color:#4A554A; margin:0; }

.mat-info-card{ background:#DDE7EC; border-radius:var(--radius-md); padding:26px 28px; color:#1B221C; }
.mat-info-card h3{ font-size:21px; margin:0 0 14px; color:#1E3D2B; }
.mat-info-list{ list-style:none; margin:0 0 18px; padding:0; display:grid; gap:12px; }
.mat-info-list li{ font-size:14.5px; line-height:1.55; color:#1B221C; padding-left:18px; position:relative; }
.mat-info-list li::before{ content:""; position:absolute; left:0; top:9px; width:6px; height:6px; border-radius:50%; background:#2C6382; }
.mat-req-box{ padding-top:16px; border-top:1px solid rgba(27,34,28,.14); font-size:13.5px; line-height:1.6; color:#4A554A; }

/* Мостик в услуги */
.mat-bridge{ background:#F2E2D0; padding:56px 0; }
.mat-bridge__in{ display:flex; align-items:center; justify-content:space-between; gap:32px; flex-wrap:wrap; }
.mat-bridge__text{ max-width:62ch; }
.mat-bridge__text h2{ font-size:clamp(24px, 2.8vw, 34px); line-height:1.15; margin:0 0 10px; color:#4A3A2C; }
.mat-bridge__text p{ font-size:16px; color:#4A3A2C; opacity:.88; margin:0; }
.mat-bridge__actions{ display:flex; gap:14px; flex-wrap:wrap; }

/* Lightbox для просмотра превью */
.mat-lightbox{
  position:fixed; inset:0; z-index:999;
  display:flex; align-items:center; justify-content:center; padding:24px;
  background:rgba(18,32,23,.84); backdrop-filter:blur(4px);
}
.mat-lightbox[hidden]{ display:none !important; }
.mat-lightbox__dialog{
  position:relative; max-width:min(1120px, 94vw); max-height:90vh;
  background:#FBFAF6; border-radius:16px; padding:18px 18px 16px;
  box-shadow:0 24px 64px rgba(0,0,0,.45); display:flex; flex-direction:column; gap:12px;
}
.mat-lightbox__head{
  display:flex; align-items:center; justify-content:space-between; gap:16px;
}
.mat-lightbox__title{ font-family:var(--font-display); font-size:18px; color:#1E3D2B; margin:0; }
.mat-lightbox__close{
  flex:0 0 auto; width:40px; height:40px; border-radius:50%;
  border:1px solid #D2D6C9; background:#FFFFFF; color:#1E3D2B;
  font-size:24px; line-height:1; cursor:pointer;
  display:inline-flex; align-items:center; justify-content:center;
}
.mat-lightbox__close:hover{ background:#B2622D; border-color:#B2622D; color:#FFFFFF; }
.mat-lightbox__body{ overflow:auto; max-height:82vh; text-align:center; }
.mat-lightbox__body img{
  display:inline-block; max-width:100%; max-height:calc(90vh - 104px); width:auto; height:auto;
  border-radius:6px; border:1px solid #D8DDD4;
}

/* Адаптивность */
@media (max-width: 1024px){
  .mat-pillars{ grid-template-columns:1fr; }
  .mat-routes__grid{ grid-template-columns:repeat(2, 1fr); }
  .mat-bundle-grid{ grid-template-columns:1fr; }
  .mat-scheme-card{ grid-template-columns:1fr; }
  .mat-manuals-grid{ grid-template-columns:1fr; }
  .mat-tools-grid{ grid-template-columns:1fr; }
  .mat-buy-grid{ grid-template-columns:1fr; }
}
@media (max-width: 640px){
  .mat-hero{ padding:32px 0 44px; }
  .mat-promo{ border-radius:14px; align-items:flex-start; }
  .mat-routes__grid{ grid-template-columns:1fr; }
  .mat-bundle{ padding:22px; }
  .mat-scheme-card{ padding:20px; }
  .mat-doc-preview{ padding:14px; }
  .mat-manual-card{ padding:20px; }
  .mat-manual-card__head{ grid-template-columns:1fr; }
  .mat-sheet{ max-width:200px; }
  .mat-tool-card{ grid-template-columns:76px 1fr; padding:16px; }
  .mat-free-card{ grid-template-columns:84px 1fr; gap:16px; padding:18px; align-items:start; }
  .mat-free-card__thumb img{ width:84px; }
  .mat-tool-card__thumb img{ width:76px; }
  .mat-buy-card{ padding:22px; }
  .mat-info-card{ padding:22px; }
  .mat-lightbox{ padding:12px; }
  .mat-lightbox__dialog{ padding:14px; }
}

/* ===== Верхний компактный блок "Начать бесплатно" (2 карточки в 1 строку) ===== */
.mat-free-top{
  background:#FFFFFF; border-top:1px solid #E2DED4; border-bottom:1px solid #E2DED4;
  padding:26px 0 30px;
}
.mat-free-top__head{
  display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between;
  gap:14px 20px; margin-bottom:18px;
}
.mat-free-top__head .eyebrow{ margin:0 0 4px; }
.mat-free-top__head h2{
  margin:0; font-size:clamp(22px, 2.4vw, 28px); line-height:1.15; color:#1E3D2B;
}
.mat-free-top__sub{
  margin:6px 0 0; font-size:15px; color:#4A554A; max-width:56ch;
}
.mat-free-top__jump{
  flex:0 0 auto; white-space:nowrap;
}
.mat-free-grid{
  display:grid; grid-template-columns:1fr; gap:16px;
}
@media (min-width:860px){
  .mat-free-grid{ grid-template-columns:1fr 1fr; gap:18px; }
}
.mat-free-item{
  display:grid; grid-template-columns:84px 1fr; gap:16px; align-items:center;
  padding:16px 18px; background:#F8F6F1; border:1px solid #DED9CD; border-radius:16px;
}
.mat-free-item__thumb{ pointer-events:none; cursor:default; 
  padding:0; border:1px solid #D2D6C9; border-radius:10px; overflow:hidden;
  background:#FFFFFF; cursor:pointer; display:block; position:relative;
}
.mat-free-item__thumb img{
  display:block; width:84px; height:118px; object-fit:cover;
}
.mat-free-item__body{ display:flex; flex-direction:column; gap:6px; min-width:0; }
.mat-free-item__tag{
  display:inline-block; align-self:flex-start; padding:2px 9px; border-radius:999px;
  background:#E8EFE6; color:#1E3D2B; font-size:11px; font-weight:600; letter-spacing:.04em;
}
.mat-free-item h3{
  margin:0; font-size:17px; line-height:1.25; color:#1E3D2B;
}
.mat-free-item p{
  margin:0; font-size:14px; line-height:1.42; color:#4A554A;
}
.mat-free-item__foot{ margin-top:4px; }
@media (max-width:520px){
  .mat-free-item{ grid-template-columns:68px 1fr; gap:12px; padding:14px; }
  .mat-free-item__thumb img{ width:68px; height:96px; }
}

/* ===== Мостик "Пособие -> Услуга" и сертификат на зачет стоимости (30 дней) ===== */
.mat-credit-grid{
  display:grid; grid-template-columns:1fr; gap:20px; align-items:stretch;
}
@media (min-width:900px){
  .mat-credit-grid{ grid-template-columns:1.1fr .9fr; gap:24px; }
}
.mat-credit-card{
  background:#FFFFFF; border:2px solid #B2622D; border-radius:20px; padding:24px 26px;
  display:flex; flex-direction:column; gap:10px;
}
.mat-credit-card__tag{
  display:inline-block; align-self:flex-start; padding:4px 12px; border-radius:999px;
  background:#F4EAE1; color:#8C491A; font-size:12px; font-weight:600; letter-spacing:.04em;
}
.mat-credit-card h3{
  margin:0; font-size:21px; line-height:1.25; color:#1E3D2B;
}
.mat-credit-card p{
  margin:0; font-size:15px; line-height:1.52; color:#3D473D;
}

  .mat-free-soon{ display:inline-flex; align-items:center; gap:6px; padding:7px 13px; border-radius:999px; background:#F0EDE4; border:1px solid #D8D4C7; color:#5C6659; font-size:13px; font-weight:500; }
</style>
</head>
<body>

<a class="skip" href="#main">К содержанию</a>

<!-- ===================== ШАПКА ===================== -->
<header class="header">
  <div class="header__in">
    <a class="logo" href="/" aria-label="Terra Nova, на главную">
      <span class="logo__mark" aria-hidden="true">
        <svg viewBox="0 0 40 40" width="38" height="38">
          <line x1="7" y1="9" x2="27" y2="9" stroke="#1B221C" stroke-width="2.2"/>
          <line x1="17" y1="9" x2="17" y2="32" stroke="#1B221C" stroke-width="2.2"/>
          <line x1="17" y1="9" x2="33" y2="32" stroke="#2C6382" stroke-width="2.2"/>
          <line x1="33" y1="9" x2="33" y2="32" stroke="#2C6382" stroke-width="2.2"/>
          <circle cx="33" cy="9" r="3.2" fill="#B2622D"/>
        </svg>
      </span>
      <span class="logo__text">
        <span class="logo__word">TERRA NOVA</span>
        <span class="logo__sub">земельный капитал</span>
      </span>
    </a>

    <nav class="nav" id="nav" aria-label="Разделы">
      <a href="/#olga">Обо мне</a>
      <a href="/#uslugi">Личные цели</a>
      <a href="/biznes/">Бизнес-задачи</a>
      <a href="/nastavnichestvo/">Наставничество</a>
      <a href="/materials/" class="nav__materials is-active" aria-current="page">Материалы</a>
      <a href="/#kak">Как работаю</a>
      <a href="/#sdelki">Сделки</a>
      <a href="/#faq">Вопросы</a>
    </nav>

    <a class="btn btn--primary btn--sm header__cta" href="/#zayavka">Обсудить</a>

    <button class="burger" id="burger" type="button" aria-label="Меню" aria-expanded="false">
      <span></span>
    </button>
  </div>
</header>

<main id="main">

<!-- ===================== HERO И ПРЕАМБУЛА ===================== -->
<section class="mat-hero">
  <div class="wrap">
    <p class="mat-hero__eyebrow">Готовые материалы для самостоятельной работы</p>
    <h1>Рабочие материалы Terra Nova</h1>
    <p class="mat-hero__sub">Пособия, схема и рабочие инструменты для тех, кто разбирается с землей самостоятельно</p>
    <?php if ($sales_open): ?>
    <p class="mat-promo"><span class="mat-promo__tag">-27%</span><span>Новогоднее предложение: скидка 27% на все материалы в честь 2027 года. Цены на странице уже указаны со скидкой</span></p>
    <?php endif; ?>
    <?php if (!$sales_open): /*sales*/ ?><p class="mat-soon"><span class="mat-soon__dot" aria-hidden="true"></span>Скоро открытие продаж</p><?php endif; /*sales*/ ?>

    <div class="mat-preamble">
      <p class="mat-preamble__lead">
        В этих материалах собрана вся практика десятков реальных сделок, торгов и отработанных отказов администрации,
        чтобы вы могли пройти путь к участку самостоятельно. Что конкретно вы получаете на руки:
      </p>
      <div class="mat-pillars">
        <article class="mat-pillar">
          <span class="mat-pillar__num">01</span>
          <h2>Понятный маршрут</h2>
          <p>От выбора стратегии до сделки: оформление без торгов от 2&nbsp;500&nbsp;₽, аукционы и банкротные торги, чтобы видеть всю картину целиком.</p>
        </article>
        <article class="mat-pillar">
          <span class="mat-pillar__num">02</span>
          <h2>Защита от дорогих ошибок</h2>
          <p>Заранее знаете, какие участки брать опасно, как посчитать предельную цену на торгах и как удержаться от переплаты на эмоциях.</p>
        </article>
        <article class="mat-pillar">
          <span class="mat-pillar__num">03</span>
          <h2>Готовые рабочие инструменты</h2>
          <p>Формулы, рабочие таблицы и проверенные шаблоны документов для ответов администрации, которые можно открыть и применить сегодня же.</p>
        </article>
      </div>
    </div>

    <div class="mat-routes">
      <p class="mat-routes__label">С чего начать под вашу задачу</p>
      <div class="mat-routes__grid">
        <a class="mat-route" href="#item-start-bundle" data-select="start-bundle" data-focus="item-start-bundle">
          <span class="mat-route__q">Подобрать участок с нуля</span>
          <span class="mat-route__a"><span>Комплект «Старт и подбор»</span><span class="mat-route__arrow" aria-hidden="true">→</span></span>
        </a>
        <a class="mat-route" href="#item-refusals-guide" data-select="refusals-guide" data-focus="item-refusals-guide">
          <span class="mat-route__q">Пришел отказ администрации</span>
          <span class="mat-route__a"><span>Пособие «Работа с отказами»</span><span class="mat-route__arrow" aria-hidden="true">→</span></span>
        </a>
        <a class="mat-route" href="#item-bankruptcy-auctions" data-select="bankruptcy-auctions" data-focus="item-bankruptcy-auctions">
          <span class="mat-route__q">Идете на торги или банкротство</span>
          <span class="mat-route__a"><span>«Психология» и «Банкротные торги»</span><span class="mat-route__arrow" aria-hidden="true">→</span></span>
        </a>
        <a class="mat-route" href="#item-full-system" data-select="full-system" data-focus="item-full-system">
          <span class="mat-route__q">Нужна вся система целиком</span>
          <span class="mat-route__a"><span><?= $sales_open ? 'Полный комплект со скидкой 30%' : 'Полный комплект материалов' ?></span><span class="mat-route__arrow" aria-hidden="true">→</span></span>
        </a>
      </div>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 0: НАЧАТЬ БЕСПЛАТНО (6 МАТЕРИАЛОВ) ===================== -->
<section class="mat-free-top" id="free-start" aria-label="Начать бесплатно">
  <div class="wrap">
    <div class="mat-free-top__head">
      <div>
        <p class="eyebrow">Бесплатный вход</p>
        <h2>Начать бесплатно</h2>
        <p class="mat-free-top__sub"><?= $free_open ? 'Шесть коротких PDF на 1-2 страницы для быстрого старта: заберите за e-mail и проверьте подход Terra Nova на практике.' : 'Шесть коротких PDF на 1-2 страницы для быстрого старта и проверки участков. Скоро их можно будет скачать бесплатно прямо здесь.' ?></p>
      </div>
      <a class="btn btn--outline btn--sm mat-free-top__jump" href="#bundles">Сразу к платным пособиям</a>
    </div>

    <?php
    $free_items = [
      [
        'slug'  => 'karta-proverki',
        'img'   => '/assets/materials/karta-proverki.webp?v=20261219f',
        'title' => 'Карта проверки участка',
        'desc'  => '5 зон риска перед покупкой, заявлением или торгами и подвох новичка в каждой, включая частную газовую трубу и нехватку лимитов по газу. Ссылки кликабельные.',
      ],
      [
        'slug'  => 'zemlya-bez-torgov',
        'img'   => '/assets/materials/zemlya-bez-torgov.webp?v=20261219f',
        'title' => 'Земля у государства без торгов от 2 500 ₽: короткий маршрут',
        'desc'  => 'Как получить участок у государства в аренду или собственность по ст. 39.18 ЗК РФ. Схему расположения готовите сами без кадастрового инженера, первые три этапа при навыке занимают 1 день.',
      ],
      [
        'slug'  => '7-krasnyh-flagov',
        'img'   => '/assets/materials/7-krasnyh-flagov.webp?v=20261219f',
        'title' => '7 красных флагов на участке, из-за которых лучше пройти мимо',
        'desc'  => 'Семь сигналов перед задатком при покупке у продавца: как заметить риск за 2 минуты и во что обходится ошибка.',
      ],
      [
        'slug'  => 'slovar-sokrashcheniy',
        'img'   => '/assets/materials/slovar-sokrashcheniy.webp?v=20261219f',
        'title' => 'Словарь земельных сокращений',
        'desc'  => '18 терминов из выписок, планов и извещений простым языком и на что каждый влияет.',
      ],
      [
        'slug'  => '5-shagov-torgi',
        'img'   => '/assets/materials/5-shagov-torgi.webp?v=20261219f',
        'title' => '5 шагов перед первыми торгами на torgi.gov.ru',
        'desc'  => 'Пять шагов от проверки участка до задатка, с ловушкой новичка на каждом шаге и кликабельными ссылками.',
      ],
      [
        'slug'  => 'chek-list-proverki',
        'img'   => '/assets/materials/chek-list-proverki.webp?v=20261219f',
        'title' => 'Чек-лист проверки участка',
        'desc'  => 'Полевой бланк для звонка продавцу и выезда на участок, с проверкой перед задатком.',
      ],
    ];
    ?>

    <div class="mat-free-grid">
      <?php foreach ($free_items as $fi): ?>
      <article class="mat-free-item" id="free-<?= htmlspecialchars($fi['slug'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="mat-free-item__thumb" aria-hidden="true">
          <img src="<?= htmlspecialchars($fi['img'], ENT_QUOTES, 'UTF-8') ?>" width="240" height="340" loading="lazy" alt="<?= htmlspecialchars($fi['title'] . ' (PDF)', ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="mat-free-item__body">
          <span class="mat-free-item__tag">Бесплатно, PDF 1 стр.</span>
          <h3><?= htmlspecialchars($fi['title'], ENT_QUOTES, 'UTF-8') ?></h3>
          <p><?= htmlspecialchars($fi['desc'], ENT_QUOTES, 'UTF-8') ?></p>
          <div class="mat-free-item__foot">
            <?php if ($free_open): ?>
              <button class="btn btn--primary btn--sm" type="button" data-free-slug="<?= htmlspecialchars($fi['slug'], ENT_QUOTES, 'UTF-8') ?>" data-free-title="<?= htmlspecialchars($fi['title'], ENT_QUOTES, 'UTF-8') ?>">Получить на почту</button>
            <?php else: ?>
              <span class="mat-free-soon">Скоро можно будет скачать</span>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 1: КОМПЛЕКТЫ ===================== -->
<section class="mat-bundles" id="bundles">
  <div class="wrap">
    <div class="mat-sec-head">
      <p class="eyebrow">Выгодные наборы</p>
      <h2>Комплекты материалов</h2>
      <p class="lead">Собрали ключевые пособия, схему и таблицы в два набора, чтобы закрыть задачу целиком.<?php if ($sales_open): ?> В полном комплекте экономия 6&nbsp;750&nbsp;₽ (-30%) от покупки по отдельности.<?php endif; ?></p>
    </div>

    <div class="mat-bundle-grid">
      <?php
      $full = $catalog['full-system'] ?? null;
      $start = $catalog['start-bundle'] ?? null;
      ?>
      <?php if ($full): ?>
      <article class="mat-bundle mat-bundle--featured" id="item-full-system">
        <div class="mat-bundle__top">
          <span class="mat-badge mat-badge--brass"><?= $sales_open ? tn_h((string)($full['badge'] ?? 'Новогодняя скидка -27%')) : 'Полная библиотека' ?></span>
          <span class="mat-format"><?= tn_h((string)($full['format'] ?? 'ZIP-архив (PDF и XLSX)')) ?></span>
        </div>
        <h3><?= tn_h((string)$full['title']) ?></h3>
        <p class="mat-bundle__desc"><?= tn_h((string)$full['description']) ?></p>
        <ul class="mat-checklist">
          <?php foreach ((array)($full['inside'] ?? []) as $line): ?>
          <li><?= tn_h((string)$line) ?></li>
          <?php endforeach; ?>
        </ul>
        <div class="mat-bundle__foot">
          <?php if ($sales_open): ?>
          <div class="mat-price-group">
            <span class="mat-price"><?= tn_h(tn_rub((int)$full['price_rub'])) ?></span>
            <?php if (!empty($full['old_price_rub'])): ?>
            <span class="mat-old-price"><?= tn_h(tn_rub((int)$full['old_price_rub'])) ?></span>
            <span class="mat-disc"><?= tn_h((string)($full['discount_label'] ?? '-27%')) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!empty($full['separate_rub'])): ?><p class="mat-sep-note">по отдельности: <?= tn_h(tn_rub((int)$full['separate_rub'])) ?></p><?php endif; ?>
          <?php endif; ?>
          <?= tn_cta($sales_open, 'full-system', 'Купить за ' . tn_rub((int)$full['price_rub']), 'btn btn--primary') ?>
        </div>
      </article>
      <?php endif; ?>

      <?php if ($start): ?>
      <article class="mat-bundle" id="item-start-bundle">
        <div class="mat-bundle__top">
          <span class="mat-badge mat-badge--pine"><?= $sales_open ? tn_h((string)($start['badge'] ?? 'Новогодняя скидка -27%')) : 'Стартовый набор' ?></span>
          <span class="mat-format"><?= tn_h((string)($start['format'] ?? 'ZIP-архив (PDF)')) ?></span>
        </div>
        <h3><?= tn_h((string)$start['title']) ?></h3>
        <p class="mat-bundle__desc"><?= tn_h((string)$start['description']) ?></p>
        <ul class="mat-checklist">
          <?php foreach ((array)($start['inside'] ?? []) as $line): ?>
          <li><?= tn_h((string)$line) ?></li>
          <?php endforeach; ?>
        </ul>
        <div class="mat-bundle__foot">
          <?php if ($sales_open): ?>
          <div class="mat-price-group">
            <span class="mat-price"><?= tn_h(tn_rub((int)$start['price_rub'])) ?></span>
            <?php if (!empty($start['old_price_rub'])): ?>
            <span class="mat-old-price"><?= tn_h(tn_rub((int)$start['old_price_rub'])) ?></span>
            <span class="mat-disc"><?= tn_h((string)($start['discount_label'] ?? '-27%')) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!empty($start['separate_rub'])): ?><p class="mat-sep-note">по отдельности: <?= tn_h(tn_rub((int)$start['separate_rub'])) ?></p><?php endif; ?>
          <?php endif; ?>
          <?= tn_cta($sales_open, 'start-bundle', 'Купить за ' . tn_rub((int)$start['price_rub']), 'btn btn--outline') ?>
        </div>
      </article>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 2: ВСЕ МАТЕРИАЛЫ ПО КАТЕГОРИЯМ ===================== -->
<section class="mat-catalog" id="catalog">
  <div class="wrap">
    <p class="mat-hero__eyebrow">Отдельные позиции и состав библиотеки</p>
    <h2>Готовые материалы</h2>
    <p class="mat-catalog__hint">Нажмите на любое превью, чтобы открыть страницу крупно и рассмотреть верстку.</p>

    <!-- Подсекция 1: СХЕМА (1) -->
    <?php $scheme = $catalog['land-scheme'] ?? null; ?>
    <?php if ($scheme): ?>
    <div class="mat-cat-label" id="scheme">Схема (1)</div>
    <article class="mat-scheme-card" id="item-land-scheme">
      <button class="mat-zoom-btn" type="button" data-zoom="/assets/materials/scheme.webp?v=2" data-zoom-title="Полная схема работы с землей (7 веток, PDF)" aria-label="Увеличить превью: Полная схема работы с землей">
        <div class="mat-doc-preview">
          <img src="/assets/materials/scheme.webp?v=2" width="1100" height="805" loading="lazy" alt="Полная схема работы с землей: 7 веток на одном листе">
        </div>
        <span class="mat-zoom-pill" aria-hidden="true">Увеличить</span>
      </button>
      <div class="mat-scheme-info">
        <h3><?= tn_h((string)$scheme['title']) ?></h3>
        <p class="mat-scheme-info__sub">Все маршруты на одном большом листе, 7 цветных веток, PDF</p>
        <p><?= tn_h((string)$scheme['description']) ?></p>
        <ul class="mat-dark-list">
          <?php foreach ((array)($scheme['inside'] ?? []) as $line): ?>
          <li><?= tn_h((string)$line) ?></li>
          <?php endforeach; ?>
        </ul>
        <div class="mat-card-foot-dark">
          <?php if ($sales_open): ?>
          <span class="mat-price-group">
            <span class="mat-price-light"><?= tn_h(tn_rub((int)$scheme['price_rub'])) ?></span>
            <?php if (!empty($scheme['old_price_rub'])): ?>
            <span class="mat-old-price"><?= tn_h(tn_rub((int)$scheme['old_price_rub'])) ?></span>
            <span class="mat-disc"><?= tn_h((string)($scheme['discount_label'] ?? '-27%')) ?></span>
            <?php endif; ?>
          </span>
          <?php endif; ?>
          <?= tn_cta($sales_open, 'land-scheme', 'Купить за ' . tn_rub((int)$scheme['price_rub']), 'btn btn--primary') ?>
        </div>
      </div>
    </article>
    <?php endif; ?>

    <!-- Подсекция 2: ПОСОБИЯ (4) -->
    <div class="mat-cat-label" id="manuals">Пособия (4)</div>
    <div class="mat-manuals-grid">
      <?php
      $manualOrder = [
        'pocket-navigator' => [
          'meta' => '39 страниц, 150+ ответов, PDF',
          'img'  => '/assets/materials/navigator.webp',
          'alt'  => 'Превью страницы пособия «Карманный навигатор по земле»',
        ],
        'refusals-guide' => [
          'meta' => '33 страницы, 5 шаблонов документов, PDF',
          'img'  => '/assets/materials/otkazy.webp',
          'alt'  => 'Превью страницы пособия «Работа с отказами»',
        ],
        'bankruptcy-auctions' => [
          'meta' => '26 страниц (2 PDF: 21 и 5 стр.), ZIP-архив',
          'img'  => '/assets/materials/bankruptcy.webp',
          'alt'  => 'Превью страницы пособия «Банкротные торги и проверка рисков»',
        ],
        'auction-psychology' => [
          'meta' => 'PDF 17+1+1 стр. и XLSX на 3 вкладки, ZIP-архив',
          'img'  => '/assets/materials/psychology.webp',
          'alt'  => 'Превью страницы пособия «Психология торгов»',
        ],
      ];
      foreach ($manualOrder as $mCode => $mCfg):
        $m = $catalog[$mCode] ?? null;
        if (!$m) continue;
      ?>
      <article class="mat-manual-card" id="item-<?= tn_h($mCode) ?>">
        <div class="mat-manual-card__head">
          <button class="mat-zoom-btn" type="button" data-zoom="<?= tn_h($mCfg['img']) ?>" data-zoom-title="<?= tn_h((string)$m['title']) ?>" aria-label="Увеличить превью: <?= tn_h((string)$m['title']) ?>">
            <div class="mat-sheet">
              <img src="<?= tn_h($mCfg['img']) ?>" width="560" height="792" loading="lazy" alt="<?= tn_h($mCfg['alt']) ?>">
            </div>
            <span class="mat-zoom-pill" aria-hidden="true">Увеличить</span>
          </button>
          <div>
            <p class="mat-manual-card__meta"><?= tn_h($mCfg['meta']) ?></p>
            <h3><?= tn_h((string)$m['title']) ?></h3>
            <p class="mat-manual-card__desc"><?= tn_h((string)$m['description']) ?></p>
          </div>
        </div>
        <ul class="mat-dark-list">
          <?php foreach ((array)($m['inside'] ?? []) as $line): ?>
          <li><?= tn_h((string)$line) ?></li>
          <?php endforeach; ?>
        </ul>
        <div class="mat-manual-card__foot">
          <?php if ($sales_open): ?>
          <span class="mat-price-group">
            <span class="mat-price-light"><?= tn_h(tn_rub((int)$m['price_rub'])) ?></span>
            <?php if (!empty($m['old_price_rub'])): ?>
            <span class="mat-old-price"><?= tn_h(tn_rub((int)$m['old_price_rub'])) ?></span>
            <span class="mat-disc"><?= tn_h((string)($m['discount_label'] ?? '-27%')) ?></span>
            <?php endif; ?>
          </span>
          <?php endif; ?>
          <?= tn_cta($sales_open, $mCode, 'Купить за ' . tn_rub((int)$m['price_rub']), 'btn btn--primary btn--sm') ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================== ЧАСТЫЕ ВОПРОСЫ ===================== -->
<section class="mat-faq" id="faq-materials">
  <div class="wrap">
    <div class="mat-sec-head">
      <p class="eyebrow">Перед покупкой</p>
      <h2>Частые вопросы о материалах</h2>
    </div>
    <div class="mat-faq__list">
      <details class="mat-faq__item">
        <summary>Подойдут ли материалы, если я никогда раньше не имел дела с землей и законами?</summary>
        <div class="mat-faq__body">Да. Все пособия написаны живым русским языком, без канцелярита и перегруженных ссылок. Если вы заходите с нуля, удобнее всего начать с комплекта «Старт и подбор» или полного комплекта: схема даст общую карту маршрутов, а навигатор ответит на рабочие вопросы по ходу.</div>
      </details>
      <details class="mat-faq__item">
        <summary>Актуальны ли материалы на 2027 год?</summary>
        <div class="mat-faq__body">Да. Вся библиотека собрана в декабре 2026 года с учетом действующих норм Земельного кодекса РФ, процедур предварительного согласования, торгов и практики администраций и Росреестра.</div>
      </details>
      <details class="mat-faq__item">
        <summary>Как быстро придут файлы после оплаты и в чем открыть калькулятор XLSX?</summary>
        <div class="mat-faq__body">Письмо со ссылкой на скачивание приходит автоматически в течение 1-2 минут после оплаты через ЮKassa (если не видите во входящих, проверьте папку «Спам»). Файлы PDF открываются на любом телефоне и компьютере, а таблицу XLSX можно открыть в Microsoft Excel, Google Таблицах, LibreOffice или Apple Numbers.</div>
      </details>
      <details class="mat-faq__item">
        <summary>Можно ли сначала купить одно пособие, а потом докупить полный комплект?</summary>
        <div class="mat-faq__body">Да. Если вы купили отдельное пособие и позже решили забрать полный комплект «Вся система Terra Nova», напишите на <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a> с указанием номера первого заказа, поможем оформить доплату разницы.</div>
      </details>
      <details class="mat-faq__item">
        <summary>Что если ссылка перестанет работать или я передумаю?</summary>
        <div class="mat-faq__body">Ссылка действует <?= $days ?> дней (до <?= $max ?> скачиваний). Если срок вышел или файл потерялся, напишите на <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a>, пришлю свежую ссылку бесплатно. Полный возврат доступен в течение 7 календарных дней до первого скачивания, а если файл поврежден или не открывается, замена или возврат в течение 30 дней.</div>
      </details>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 3: ФОРМА ОПЛАТЫ ===================== -->
<section class="mat-buy" id="buy">
  <div class="wrap">
    <?php if ($sales_open): /*sales*/ ?>
    <div class="mat-sec-head">
      <p class="eyebrow">Оформление заказа</p>
      <h2>Получить материалы</h2>
      <p class="lead">Выберите позицию, укажите почту и оплатите заказ через ЮKassa. Ссылка на скачивание придет сразу после оплаты.</p>
    </div>
    <?php else: /*sales*/ ?>
    <div class="mat-sec-head">
      <p class="eyebrow">Скоро открытие продаж</p>
      <h2>Продажи откроются совсем скоро</h2>
    </div>
    <?php endif; /*sales*/ ?>

    <div class="mat-buy-grid">
      <?php if ($sales_open): /*sales*/ ?>
      <div class="mat-buy-card">
        <?php if ($err !== ''): ?>
        <div class="mat-err" role="alert"><?= tn_h($err) ?></div>
        <?php endif; ?>

        <form method="post" action="/api/payment-create.php" id="buy-form">
          <input type="hidden" name="csrf" value="<?= tn_h($csrf) ?>">
          <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true">
            <label for="f-website">Не заполняйте это поле</label>
            <input id="f-website" type="text" name="website" tabindex="-1" autocomplete="off">
          </div>

          <div class="mat-selected-box" id="selected-box" aria-live="polite">
            <p class="mat-selected-box__kicker">Выбранный материал</p>
            <div class="mat-selected-box__row">
              <p class="mat-selected-box__title" id="sel-title"><?= tn_h((string)($selectedItem['title'] ?? '')) ?></p>
              <span class="mat-selected-box__prices">
                <span class="mat-old-price" id="sel-old"><?= !empty($selectedItem['old_price_rub']) ? tn_h(tn_rub((int)$selectedItem['old_price_rub'])) : '' ?></span>
                <span class="mat-selected-box__price" id="sel-price"><?= tn_h(tn_rub((int)($selectedItem['price_rub'] ?? 0))) ?></span>
                <span class="mat-disc"><?= tn_h((string)($m['discount_label'] ?? '-27%')) ?></span>
              </span>
            </div>
            <p class="mat-selected-box__fmt" id="sel-format">Формат: <?= tn_h((string)($selectedItem['format'] ?? '')) ?></p>
          </div>

          <div class="mat-field">
            <label for="guide-select">Изменить выбор</label>
            <select id="guide-select" name="guide" required>
              <?php foreach ($catalog as $code => $g): ?>
              <option value="<?= tn_h($code) ?>" <?= $code === $selected ? 'selected' : '' ?>>
                <?= tn_h((string)$g['title']) ?>, <?= tn_h(tn_rub((int)$g['price_rub'])) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mat-field">
            <label for="f-email">E-mail для доставки материалов и чека</label>
            <input id="f-email" type="email" name="email" required autocomplete="email" placeholder="you@example.ru">
          </div>

          <div class="mat-field">
            <label for="f-name">Имя (по желанию)</label>
            <input id="f-name" type="text" name="name" autocomplete="name" placeholder="Как к вам обращаться">
          </div>

          <label class="mat-consent">
            <input type="checkbox" name="consent_pd" value="1" required>
            <span>
              Даю <a href="/soglasie/">согласие на обработку персональных данных</a>, ознакомлен(а) с
              <a href="/privacy/">политикой конфиденциальности</a> и принимаю условия
              <a href="/oferta/">публичной оферты</a>.
            </span>
          </label>

          <button class="btn btn--primary mat-submit" id="pay-btn" type="submit">
            Оплатить <?= tn_h(tn_rub((int)($selectedItem['price_rub'] ?? 0))) ?>
          </button>
        </form>
      </div>
      <?php else: /*sales*/ ?>
      <div class="mat-buy-card mat-soon-card">
        <p class="mat-soon"><span class="mat-soon__dot" aria-hidden="true"></span>Скоро открытие продаж</p>
        <h3>Материалы почти готовы к выдаче</h3>
        <p>Продажи материалов откроются совсем скоро. Подпишитесь на Телеграм-канал Terra Nova, чтобы узнать об открытии первыми</p>
        <a class="btn btn--primary" href="https://t.me/terranova_zemlya" target="_blank" rel="noopener">Узнать об открытии в Телеграме</a>
      </div>
      <?php endif; /*sales*/ ?>

      <div class="mat-aside-stack">
        <div class="mat-author-card">
          <img src="/assets/img/olga-square.webp" width="64" height="64" loading="lazy" alt="Ольга Грошева, основатель Terra Nova">
          <div>
            <strong>Ольга Грошева, практик Terra Nova</strong>
            <p>В материалах собран опыт 364 заявок, десятков торгов, отработанных отказов и оформленных участков по всей России.</p>
          </div>
        </div>

        <aside class="mat-info-card">
          <h3>Что вы получаете</h3>
          <ul class="mat-info-list">
            <li><strong>Удобный формат:</strong> отдельные пособия и схема приходят в PDF, а составные наборы и комплекты, в одном ZIP-архиве с файлами PDF и XLSX.</li>
            <li><strong>Быстрая доставка:</strong> сразу после оплаты письмо с личной ссылкой придет с адреса <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a>. Ссылка работает <?= $days ?> дней, скачать можно до <?= $max ?> раз.</li>
            <li><strong>Официальный чек:</strong> оплата проходит через ЮKassa (карта, СБП, SberPay), кассовый чек по 54-ФЗ приходит отдельным письмом.</li>
            <li><strong>Прозрачный возврат:</strong> полный возврат в течение 7 календарных дней до первого скачивания (факт скачивания фиксируется на сервере). Если файл поврежден или не открывается, замена или возврат в течение 30 дней.</li>
          </ul>
          <div class="mat-req-box">
            <strong>Продавец:</strong> ИП Грошева Ольга Николаевна<br>
            ИНН 371501385780, ОГРНИП 326784700130136, УСН (НДС не облагается)<br>
            Почта поддержки: <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a>
          </div>
        </aside>
      </div>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 4: МОСТИК В УСЛУГИ И ЗАЧЕТ СТОИМОСТИ ===================== -->
<section class="mat-bridge" id="services-bridge">
  <div class="wrap mat-credit-grid">
    <div class="mat-bridge__text">
      <p class="eyebrow">Следующий шаг</p>
      <h2>Уже присмотрели конкретный участок и боитесь ошибиться?</h2>
      <p>Если времени разбираться самостоятельно нет, закажите «Вердикт по участку»<?php if ($sales_open): ?> (от 20&nbsp;000&nbsp;₽)<?php endif; ?>: я проверю лот по 9 параметрам и дам письменный ответ, стоит ли его брать и какие расходы всплывут после сделки. Если вы уже покупали материалы Terra Nova в последние 30 дней, их стоимость вычтем из цены проверки.</p>
      <div class="mat-bridge__actions" style="margin-top:18px">
        <a class="btn btn--primary" href="/#zayavka">Заказать «Вердикт по участку»</a>
        <a class="btn btn--outline" href="/#uslugi">Смотреть все услуги</a>
      </div>
    </div>

    <aside class="mat-credit-card" id="credit-certificate">
      <span class="mat-credit-card__tag">Сертификат на зачет стоимости (30 дней)</span>
      <h3>100% цены пособия или комплекта засчитаем в оплату прочих услуг по сопровождению</h3>
      <p>Если после изучения материалов вы решите передать проверку или оформление участка мне, 100% стоимости купленного пособия или комплекта засчитаем в оплату прочих услуг по сопровождению.</p>
      <p>Условие действует 30 календарных дней с даты заказа: просто укажите номер заказа при обращении на <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a> или в <a href="https://t.me/Grosheva_OlgaN" target="_blank" rel="noopener">Telegram</a>.</p>
    </aside>
  </div>
</section>

</main>

<!-- ===================== ПОДВАЛ ===================== -->
<svg class="wave" viewBox="0 0 1440 80" preserveAspectRatio="none" aria-hidden="true">
  <path d="M0,48 C240,4 420,4 720,40 C1020,76 1200,76 1440,32 L1440,80 L0,80 Z"/>
</svg>
<footer class="footer">
  <div class="wrap footer__in">
    <div class="footer__brand">
      <span class="logo__word logo__word--light">TERRA NOVA</span>
      <span class="logo__sub logo__sub--light">земельный капитал</span>
      <p class="footer__slogan">Земля: капитал, который остается</p>
    </div>

    <div class="footer__col">
      <h4>Разделы</h4>
      <a href="/#olga">Обо мне</a>
      <a href="/#uslugi">Личные цели</a>
      <a href="/biznes/">Бизнес-задачи</a>
      <a href="/nastavnichestvo/">Наставничество</a>
      <a href="/materials/">Материалы</a>
      <a href="/#sdelki">Примеры сделок</a>
      <a href="/#faq">Вопросы</a>
    </div>

    <div class="footer__col">
      <h4>Каналы</h4>
      <a href="https://max.ru/u/f9LHodD0cOKMy3I-wxcDn6MgKxaqauPcv8mCe7NFagFtwCGiLm3PgoP_JBg" target="_blank" rel="noopener">Написать в MAX</a>
      <a href="https://t.me/terranova_zemlya" target="_blank" rel="noopener">Telegram-канал</a>
      <a href="https://t.me/Grosheva_OlgaN" target="_blank" rel="noopener">Написать в Telegram</a>
    </div>

    <div class="footer__col footer__col--req">
      <h4>Реквизиты</h4>
      <p>ИП Грошева Ольга Николаевна<br>
         ИНН 371501385780<br>
         ОГРНИП 326784700130136</p>
      <p>Вопросы по материалам и заказам: <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a></p>
      <a href="/oferta/">Публичная оферта</a>
      <a href="/privacy/">Политика конфиденциальности</a>
      <a href="/soglasie/">Согласие на обработку данных</a>
    </div>
  </div>

  <div class="wrap footer__bottom">
    <p>© 2026 Terra Nova, Ольга Грошева</p>
    <p>Информационно-практические материалы для самостоятельной работы. Не являются индивидуальной юридической или инвестиционной рекомендацией.</p>
  </div>
</footer>

<!-- ===================== LIGHTBOX ДЛЯ ПРЕВЬЮ ===================== -->
<div class="mat-lightbox" id="mat-lightbox" role="dialog" aria-modal="true" aria-labelledby="lb-title" hidden>
  <div class="mat-lightbox__dialog">
    <div class="mat-lightbox__head">
      <p class="mat-lightbox__title" id="lb-title"></p>
      <button class="mat-lightbox__close" id="lb-close" type="button" aria-label="Закрыть просмотр">&times;</button>
    </div>
    <div class="mat-lightbox__body">
      <img id="lb-img" src="" alt="">
    </div>
  </div>
</div>

<script src="/assets/js/main.js?v=20261219b"></script>
<script src="/assets/js/free-modal.js?v=20261219e" defer></script>
<script>
(function(){
  var items = <?= json_encode($jsCatalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var sel = document.getElementById('guide-select');
  var titleEl = document.getElementById('sel-title');
  var priceEl = document.getElementById('sel-price');
  var oldEl = document.getElementById('sel-old');
  var fmtEl = document.getElementById('sel-format');
  var payBtn = document.getElementById('pay-btn');
  var buyForm = document.getElementById('buy-form');
  var buySection = document.getElementById('buy');
  var emailInput = document.getElementById('f-email');

  function applySelection(code) {
    var item = items[code];
    if (!item) return;
    if (sel) sel.value = code;
    if (titleEl) titleEl.textContent = item.title;
    if (priceEl) priceEl.textContent = item.price_fmt;
    if (oldEl) oldEl.textContent = item.old_fmt || '';
    if (fmtEl) fmtEl.textContent = 'Формат: ' + item.format;
    if (payBtn) payBtn.textContent = 'Оплатить ' + item.price_fmt;
  }

  if (sel) {
    sel.addEventListener('change', function(){ applySelection(sel.value); });
  }

  document.querySelectorAll('[data-buy]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var code = btn.getAttribute('data-buy');
      applySelection(code);
      if (buySection) {
        buySection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        setTimeout(function(){ if (emailInput) emailInput.focus({ preventScroll: true }); }, 450);
      }
    });
  });

  document.querySelectorAll('[data-select]').forEach(function(link){
    link.addEventListener('click', function(){
      var code = link.getAttribute('data-select');
      if (code && items[code]) applySelection(code);
      var focusId = link.getAttribute('data-focus');
      if (focusId) {
        var target = document.getElementById(focusId);
        if (target) {
          target.classList.remove('is-highlighted');
          void target.offsetWidth;
          target.classList.add('is-highlighted');
        }
      }
    });
  });

  if (buyForm && payBtn) {
    buyForm.addEventListener('submit', function(){
      if (!buyForm.checkValidity()) return;
      payBtn.disabled = true;
      payBtn.textContent = 'Переходим к оплате...';
    });
  }

  // Lightbox для всех превью
  var lb = document.getElementById('mat-lightbox');
  var lbImg = document.getElementById('lb-img');
  var lbTitle = document.getElementById('lb-title');
  var lbClose = document.getElementById('lb-close');
  var lastOpener = null;

  function openLightbox(src, title, opener) {
    if (!lb || !lbImg) return;
    lastOpener = opener || null;
    lbImg.src = src;
    lbImg.alt = title || '';
    if (lbTitle) lbTitle.textContent = title || '';
    lb.hidden = false;
    document.body.style.overflow = 'hidden';
    if (lbClose) lbClose.focus();
  }

  function closeLightbox() {
    if (!lb || lb.hidden) return;
    lb.hidden = true;
    document.body.style.overflow = '';
    if (lastOpener && typeof lastOpener.focus === 'function') lastOpener.focus();
  }

  document.querySelectorAll('[data-zoom]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var img = btn.querySelector('img');
      var src = (img && img.getAttribute('src')) || btn.getAttribute('data-zoom');
      var title = btn.getAttribute('data-zoom-title') || (img && img.alt) || '';
      openLightbox(src, title, btn);
    });
  });

  if (lbClose) lbClose.addEventListener('click', closeLightbox);
  if (lb) {
    lb.addEventListener('click', function(e){
      if (e.target === lb) closeLightbox();
    });
  }
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') closeLightbox();
  });
})();
</script>
</body>
</html>
