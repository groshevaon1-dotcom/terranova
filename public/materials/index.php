<?php
// Витрина цифровых материалов Terra Nova. Каталог: /data/guides.json. Оплата: /api/payment-create.php.
declare(strict_types=1);
require __DIR__ . '/../api/_guides.php';

$csrf = tn_csrf_token();
$cfg = tn_config();
$days = max(1, (int)($cfg['download_ttl_days'] ?? 7));
$max = max(1, (int)($cfg['download_max'] ?? 5));
$contact = (string)($cfg['guides_contact_email'] ?? 'info@terranov.ru');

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
        'price' => (int)($g['price_rub'] ?? 0),
        'price_fmt' => tn_rub((int)($g['price_rub'] ?? 0)),
        'old_fmt' => !empty($g['old_price_rub']) ? tn_rub((int)$g['old_price_rub']) : '',
    ];
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Рабочие материалы Terra Nova — пособия, схема и инструменты по земле</title>
<meta name="description" content="8 готовых материалов для самостоятельной работы с землей: полная схема стратегий, 4 подробных пособия, шаблоны документов, список проверки участка и калькулятор предельной цены.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Literata:opsz,wght@7..72,400;7..72,600&display=swap" rel="stylesheet">
<link rel="icon" href="/favicon.svg?v=20260928" type="image/svg+xml">
<link rel="icon" href="/favicon.ico?v=20260928" sizes="any">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=20260928">
<link rel="stylesheet" href="/assets/css/style.css?v=20260926a">
<style>
/* ===== Витрина материалов Terra Nova (Дизайн-система v3) ===== */
.mat-hero{
  background:var(--forest);
  background-image:
    linear-gradient(rgba(207,224,198,.055) 1px, transparent 1px),
    linear-gradient(90deg, rgba(207,224,198,.055) 1px, transparent 1px);
  background-size:48px 48px;
  color:var(--text-inv);
  padding:48px 0 64px;
}
.mat-hero__bar{
  display:flex;
  justify-content:space-between;
  align-items:center;
  gap:16px;
  padding-bottom:16px;
  margin-bottom:36px;
  border-bottom:1px solid rgba(244,243,238,.28);
  font-size:12px;
  letter-spacing:.18em;
  text-transform:uppercase;
  color:rgba(244,243,238,.78);
}
.mat-hero__eyebrow{
  font-size:12px;
  font-weight:600;
  letter-spacing:.16em;
  text-transform:uppercase;
  color:#D9A773;
  margin:0 0 12px;
}
.mat-hero h1{
  color:var(--text-inv);
  font-size:clamp(34px, 4.6vw, 54px);
  line-height:1.06;
  max-width:18ch;
}
.mat-hero__sub{
  font-size:clamp(18px, 1.8vw, 22px);
  line-height:1.45;
  color:rgba(244,243,238,.88);
  max-width:56ch;
  margin:16px 0 0;
}
.mat-preamble{
  margin-top:32px;
  padding:28px;
  border-radius:var(--radius-md);
  background:rgba(251,250,246,.07);
  border:1px solid rgba(207,224,198,.2);
}
.mat-preamble__lead{
  font-size:17px;
  line-height:1.6;
  color:var(--text-inv);
  max-width:72ch;
  margin:0 0 22px;
}
.mat-pillars{
  display:grid;
  grid-template-columns:repeat(3, 1fr);
  gap:18px;
}
.mat-pillar{
  background:rgba(16,35,24,.55);
  border:1px solid rgba(207,224,198,.16);
  border-radius:12px;
  padding:18px 20px;
}
.mat-pillar__num{
  display:inline-block;
  font-family:var(--font-display);
  font-size:13px;
  color:#D9A773;
  letter-spacing:.08em;
  margin-bottom:6px;
}
.mat-pillar h2{
  font-family:var(--font-display);
  font-size:19px;
  line-height:1.25;
  color:var(--text-inv);
  margin:0 0 8px;
}
.mat-pillar p{
  font-size:14.5px;
  line-height:1.55;
  color:rgba(244,243,238,.82);
  margin:0;
}
.mat-routes{
  margin-top:28px;
}
.mat-routes__label{
  font-size:12px;
  font-weight:600;
  letter-spacing:.14em;
  text-transform:uppercase;
  color:var(--shoot);
  margin:0 0 12px;
}
.mat-routes__grid{
  display:grid;
  grid-template-columns:repeat(4, 1fr);
  gap:12px;
}
.mat-route{
  display:flex;
  flex-direction:column;
  justify-content:space-between;
  gap:8px;
  padding:14px 16px;
  border-radius:12px;
  background:rgba(251,250,246,.05);
  border:1px solid rgba(207,224,198,.18);
  color:var(--text-inv);
  text-decoration:none;
  transition:border-color .2s ease, background .2s ease;
}
.mat-route:hover{
  color:var(--text-inv);
  border-color:#D9A773;
  background:rgba(251,250,246,.1);
}
.mat-route__q{
  font-size:13.5px;
  color:rgba(244,243,238,.74);
  line-height:1.4;
}
.mat-route__a{
  font-size:14.5px;
  font-weight:600;
  color:var(--shoot);
  line-height:1.35;
}

/* ===== Комплекты ===== */
.mat-bundles{
  padding:64px 0;
  background:var(--bg);
}
.mat-sec-head{
  margin-bottom:32px;
}
.mat-sec-head h2{
  margin-top:6px;
}
.mat-bundle-grid{
  display:grid;
  grid-template-columns:1.12fr .88fr;
  gap:24px;
  align-items:stretch;
}
.mat-bundle{
  position:relative;
  display:flex;
  flex-direction:column;
  background:var(--surface);
  border:1px solid var(--border);
  border-radius:var(--radius-md);
  padding:30px;
  box-shadow:var(--shadow-soft);
}
.mat-bundle--featured{
  border:2px solid var(--forest);
  background:linear-gradient(180deg, #FBFAF6 0%, #F3F6F1 100%);
}
.mat-bundle__top{
  display:flex;
  justify-content:space-between;
  align-items:center;
  gap:12px;
  flex-wrap:wrap;
  margin-bottom:14px;
}
.mat-badge{
  display:inline-flex;
  align-items:center;
  padding:5px 12px;
  border-radius:var(--radius-pill);
  font-size:12.5px;
  font-weight:600;
  letter-spacing:.03em;
}
.mat-badge--brass{
  background:var(--brass);
  color:var(--text-inv);
}
.mat-badge--pine{
  background:var(--shoot);
  color:var(--forest);
}
.mat-format{
  font-size:13px;
  color:var(--text-2);
  font-weight:500;
}
.mat-bundle h3{
  font-size:clamp(22px, 2.2vw, 27px);
  line-height:1.18;
  margin:0 0 12px;
}
.mat-bundle__desc{
  font-size:15.5px;
  color:var(--text-2);
  margin:0 0 18px;
}
.mat-checklist{
  list-style:none;
  margin:0 0 24px;
  padding:0;
  display:grid;
  gap:10px;
}
.mat-checklist li{
  position:relative;
  padding-left:20px;
  font-size:14.5px;
  line-height:1.5;
  color:var(--text);
}
.mat-checklist li::before{
  content:"";
  position:absolute;
  left:0;
  top:8px;
  width:7px;
  height:7px;
  border-radius:50%;
  background:var(--brass);
}
.mat-bundle__foot{
  margin-top:auto;
  padding-top:18px;
  border-top:1px solid var(--border);
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:16px;
  flex-wrap:wrap;
}
.mat-price-group{
  display:flex;
  align-items:baseline;
  gap:10px;
}
.mat-price{
  font-family:var(--font-display);
  font-size:30px;
  font-weight:600;
  color:var(--forest);
  line-height:1;
}
.mat-old-price{
  font-size:16px;
  color:var(--text-2);
  text-decoration:line-through;
}

/* ===== Темная витрина категорий (в духе референса с реальными превью) ===== */
.mat-catalog{
  background:var(--forest);
  background-image:
    linear-gradient(rgba(207,224,198,.05) 1px, transparent 1px),
    linear-gradient(90deg, rgba(207,224,198,.05) 1px, transparent 1px);
  background-size:44px 44px;
  color:var(--text-inv);
  padding:72px 0;
}
.mat-catalog h2{
  color:var(--text-inv);
}
.mat-cat-label{
  display:flex;
  align-items:center;
  gap:16px;
  margin:44px 0 24px;
  font-size:13px;
  font-weight:600;
  letter-spacing:.18em;
  text-transform:uppercase;
  color:#D9A773;
}
.mat-cat-label::after{
  content:"";
  flex:1;
  height:1px;
  background:rgba(244,243,238,.18);
}
.mat-scheme-card{
  display:grid;
  grid-template-columns:1.05fr .95fr;
  gap:36px;
  align-items:center;
  padding:32px;
  border-radius:var(--radius-md);
  background:rgba(251,250,246,.06);
  border:1px solid rgba(207,224,198,.2);
}
.mat-doc-preview{
  position:relative;
  display:flex;
  align-items:center;
  justify-content:center;
  padding:8px;
}
.mat-doc-preview img{
  width:100%;
  height:auto;
  border-radius:4px;
  background:#FBFAF6;
  padding:6px;
  transform:rotate(-1.2deg);
  box-shadow:0 18px 36px rgba(7,18,12,.45);
}
.mat-scheme-info h3{
  color:var(--text-inv);
  font-size:clamp(24px, 2.5vw, 32px);
  line-height:1.15;
  margin:0 0 10px;
}
.mat-scheme-info__sub{
  color:#D9A773;
  font-size:15px;
  margin:0 0 14px;
}
.mat-scheme-info p{
  color:rgba(244,243,238,.88);
  font-size:15.5px;
  line-height:1.58;
}
.mat-dark-list{
  list-style:none;
  margin:14px 0 22px;
  padding:0;
  display:grid;
  gap:8px;
}
.mat-dark-list li{
  position:relative;
  padding-left:16px;
  font-size:14px;
  line-height:1.48;
  color:rgba(244,243,238,.84);
}
.mat-dark-list li::before{
  content:"";
  position:absolute;
  left:0;
  top:8px;
  width:5px;
  height:5px;
  border-radius:50%;
  background:#D9A773;
}
.mat-card-foot-dark{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:16px;
  flex-wrap:wrap;
  padding-top:16px;
  border-top:1px solid rgba(244,243,238,.16);
}
.mat-price-light{
  font-family:var(--font-display);
  font-size:26px;
  font-weight:600;
  color:var(--text-inv);
}

/* Пособия 2x2 с реальными превью страниц */
.mat-manuals-grid{
  display:grid;
  grid-template-columns:repeat(2, 1fr);
  gap:24px;
}
.mat-manual-card{
  display:flex;
  flex-direction:column;
  background:rgba(251,250,246,.06);
  border:1px solid rgba(207,224,198,.18);
  border-radius:var(--radius-md);
  padding:26px;
}
.mat-manual-card__head{
  display:grid;
  grid-template-columns:156px 1fr;
  gap:22px;
  align-items:start;
  margin-bottom:14px;
}
.mat-sheet{
  position:relative;
  padding:4px 8px 6px 2px;
}
.mat-sheet::before{
  content:"";
  position:absolute;
  inset:0 2px 10px 10px;
  border:1px solid rgba(244,243,238,.3);
  border-radius:3px;
  transform:rotate(3deg);
  pointer-events:none;
}
.mat-sheet img{
  position:relative;
  width:100%;
  height:auto;
  border-radius:3px;
  background:#FBFAF6;
  padding:3px;
  transform:rotate(-1.8deg);
  box-shadow:0 14px 26px rgba(7,18,12,.42);
}
.mat-manual-card__meta{
  font-size:13px;
  color:#D9A773;
  margin:0 0 6px;
  font-weight:500;
}
.mat-manual-card h3{
  color:var(--text-inv);
  font-size:21px;
  line-height:1.22;
  margin:0 0 10px;
}
.mat-manual-card__desc{
  font-size:14.5px;
  line-height:1.52;
  color:rgba(244,243,238,.88);
  margin:0;
}
.mat-manual-card__foot{
  margin-top:auto;
  padding-top:16px;
  border-top:1px solid rgba(244,243,238,.14);
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:14px;
  flex-wrap:wrap;
}

/* Рабочие инструменты (3) с реальными превью */
.mat-tools-grid{
  display:grid;
  grid-template-columns:repeat(3, 1fr);
  gap:20px;
}
.mat-tool-card{
  display:grid;
  grid-template-columns:92px 1fr;
  gap:16px;
  align-items:start;
  background:rgba(251,250,246,.05);
  border:1px solid rgba(207,224,198,.18);
  border-radius:14px;
  padding:18px;
}
.mat-tool-card__thumb img{
  width:92px;
  height:auto;
  border-radius:3px;
  background:#FBFAF6;
  padding:2px;
  transform:rotate(-1.5deg);
  box-shadow:0 10px 18px rgba(7,18,12,.38);
}
.mat-tool-card h3{
  color:var(--text-inv);
  font-size:17px;
  line-height:1.25;
  margin:0 0 6px;
}
.mat-tool-card p{
  font-size:13.5px;
  line-height:1.5;
  color:rgba(244,243,238,.8);
  margin:0 0 10px;
}
.mat-tool-card__note{
  font-size:12.5px;
  color:#D9A773;
  margin:0 0 8px;
}
.mat-tool-card__link{
  display:inline-block;
  font-size:13.5px;
  font-weight:600;
  color:var(--shoot);
  text-decoration:underline;
  text-underline-offset:3px;
  background:none;
  border:0;
  padding:0;
  cursor:pointer;
  font-family:var(--font-body);
}
.mat-tool-card__link:hover{
  color:#D9A773;
}

/* ===== Форма оплаты ===== */
.mat-buy{
  padding:72px 0;
  background:var(--bg);
}
.mat-buy-grid{
  display:grid;
  grid-template-columns:1.15fr .85fr;
  gap:32px;
  align-items:start;
}
.mat-buy-card{
  background:var(--surface);
  border:1px solid var(--border);
  border-radius:var(--radius-md);
  padding:32px;
  box-shadow:var(--shadow-soft);
}
.mat-selected-box{
  background:#EEF4EB;
  border:1px solid #C5D7BE;
  border-radius:12px;
  padding:18px 20px;
  margin-bottom:20px;
}
.mat-selected-box__kicker{
  font-size:12px;
  font-weight:600;
  letter-spacing:.12em;
  text-transform:uppercase;
  color:var(--spruce);
  margin:0 0 6px;
}
.mat-selected-box__row{
  display:flex;
  justify-content:space-between;
  align-items:baseline;
  gap:16px;
  flex-wrap:wrap;
}
.mat-selected-box__title{
  font-family:var(--font-display);
  font-size:20px;
  color:var(--forest);
  margin:0;
}
.mat-selected-box__price{
  font-family:var(--font-display);
  font-size:22px;
  font-weight:600;
  color:var(--forest);
  white-space:nowrap;
}
.mat-selected-box__fmt{
  font-size:13.5px;
  color:var(--spruce);
  margin:6px 0 0;
}
.mat-field{
  margin-bottom:18px;
}
.mat-field label{
  display:block;
  font-size:14px;
  font-weight:600;
  color:var(--text);
  margin-bottom:6px;
}
.mat-field select,
.mat-field input[type="email"],
.mat-field input[type="text"]{
  width:100%;
  font-family:var(--font-body);
  font-size:16px;
  color:var(--text);
  background:#fff;
  border:1px solid var(--border);
  border-radius:10px;
  padding:13px 14px;
  transition:border-color .15s ease;
}
.mat-field select:focus,
.mat-field input:focus{
  border-color:var(--forest);
  outline:2px solid rgba(30,61,43,.16);
}
.mat-err{
  background:#FCECE8;
  border:1px solid #E3B3A8;
  color:#7A2416;
  border-radius:10px;
  padding:14px 16px;
  font-size:14.5px;
  margin-bottom:20px;
}
.mat-consent{
  display:flex;
  align-items:flex-start;
  gap:10px;
  font-size:13.5px;
  line-height:1.5;
  color:var(--text-2);
  margin:18px 0 22px;
  cursor:pointer;
}
.mat-consent input{
  margin-top:3px;
  flex:0 0 auto;
  width:18px;
  height:18px;
  accent-color:var(--forest);
}
.mat-submit{
  width:100%;
  justify-content:center;
  padding:16px 24px;
  font-size:17px;
}
.mat-info-card{
  background:var(--bg-cold);
  border-radius:var(--radius-md);
  padding:28px;
  color:var(--text);
}
.mat-info-card h3{
  font-size:21px;
  margin:0 0 14px;
}
.mat-info-list{
  list-style:none;
  margin:0 0 20px;
  padding:0;
  display:grid;
  gap:12px;
}
.mat-info-list li{
  font-size:14.5px;
  line-height:1.55;
  color:var(--text);
  padding-left:18px;
  position:relative;
}
.mat-info-list li::before{
  content:"";
  position:absolute;
  left:0;
  top:9px;
  width:6px;
  height:6px;
  border-radius:50%;
  background:var(--lake);
}
.mat-req-box{
  padding-top:16px;
  border-top:1px solid rgba(27,34,28,.14);
  font-size:13.5px;
  line-height:1.6;
  color:var(--text-2);
}

/* ===== Мостик в услуги ===== */
.mat-bridge{
  background:var(--clay);
  padding:56px 0;
}
.mat-bridge__in{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:32px;
  flex-wrap:wrap;
}
.mat-bridge__text{
  max-width:62ch;
}
.mat-bridge__text h2{
  font-size:clamp(24px, 2.8vw, 34px);
  line-height:1.15;
  margin:0 0 10px;
  color:var(--peat);
}
.mat-bridge__text p{
  font-size:16px;
  color:var(--peat);
  opacity:.88;
  margin:0;
}
.mat-bridge__actions{
  display:flex;
  gap:14px;
  flex-wrap:wrap;
}

/* ===== Адаптивность ===== */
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
  .mat-hero__bar{ flex-direction:column; align-items:flex-start; gap:6px; margin-bottom:24px; }
  .mat-preamble{ padding:20px; }
  .mat-routes__grid{ grid-template-columns:1fr; }
  .mat-bundle{ padding:22px; }
  .mat-scheme-card{ padding:20px; }
  .mat-manual-card{ padding:20px; }
  .mat-manual-card__head{ grid-template-columns:1fr; }
  .mat-sheet{ width:170px; }
  .mat-buy-card{ padding:22px; }
  .mat-info-card{ padding:22px; }
}

/* ===== Светлая палитра (правка Ольги: меньше зеленого) ===== */
.mat-hero{ background:#F4F1EA; background-image:none; color:#1E3D2B; padding:56px 0 64px; }
.mat-hero h1{ color:#1E3D2B; }
.mat-hero__sub{ color:#4A554A; }
.mat-hero__eyebrow{ color:#8C5225; }
.mat-preamble{ background:transparent; border:0; padding:0; }
.mat-preamble__lead{ color:#333A31; }
.mat-pillar{ background:#FFFFFF; border:1px solid #D8DDD4; box-shadow:0 3px 14px rgba(24,40,28,.06); }
.mat-pillar__num{ color:#B2622D; font-weight:600; }
.mat-pillar h2{ color:#1E3D2B; }
.mat-pillar p{ color:#4A554A; }
.mat-routes__label{ color:#2C5439; }
.mat-route{ background:#EEF3F5; border:1px solid #D8DDD4; color:#1E3D2B; }
.mat-route:hover{ background:#FFFFFF; border-color:#B2622D; color:#1E3D2B; }
.mat-route__q{ color:#4A554A; }
.mat-route__a{ color:#1E3D2B; }
.mat-bundles{ background:#FFFFFF; border-top:1px solid #E4E1D8; border-bottom:1px solid #E4E1D8; }
.mat-bundle{ background:#F7F5F0; }
.mat-bundle--featured{ background:#FFFFFF; border:2px solid #1E3D2B; }
.mat-badge--pine{ background:#DCE9D5; color:#1E3D2B; }
.mat-catalog{ background:#F4F1EA; background-image:none; color:#1E3D2B; }
.mat-catalog h2{ color:#1E3D2B; }
.mat-cat-label{ color:#8C5225; }
.mat-cat-label::after{ background:#D8DDD4; }
.mat-scheme-card,.mat-manual-card{ background:#FFFFFF; border:1px solid #D8DDD4; box-shadow:0 3px 14px rgba(24,40,28,.06); }
.mat-doc-preview{ background:#EBF0EC; border-radius:12px; padding:24px; }
.mat-doc-preview img{ box-shadow:0 12px 26px rgba(24,40,28,.18); }
.mat-sheet{ background:#F1F4F1; border-radius:10px; padding:14px; }
.mat-sheet::before{ display:none; }
.mat-sheet img{ box-shadow:0 8px 18px rgba(24,40,28,.18); border:1px solid #D8DDD4; }
.mat-scheme-info h3,.mat-manual-card h3,.mat-tool-card h3{ color:#1E3D2B; }
.mat-scheme-info__sub,.mat-manual-card__meta,.mat-tool-card__note{ color:#8C5225; }
.mat-scheme-info p,.mat-manual-card__desc{ color:#333A31; }
.mat-dark-list li{ color:#333A31; }
.mat-dark-list li::before{ background:#B2622D; }
.mat-card-foot-dark,.mat-manual-card__foot{ border-top:1px solid #E4E1D8; }
.mat-price-light{ color:#1E3D2B; }
.mat-tool-card{ background:#FFFFFF; border:1px solid #D8DDD4; }
.mat-tool-card p{ color:#4A554A; }
.mat-tool-card__thumb img{ border:1px solid #D8DDD4; box-shadow:0 6px 14px rgba(24,40,28,.16); }
.mat-tool-card__link{ color:#B2622D; }
.mat-tool-card__link:hover{ color:#8C491A; }
.mat-buy{ background:#FFFFFF; }

.mat-promo{display:inline-flex;align-items:center;gap:12px;margin:22px 0 0;padding:10px 18px 10px 10px;background:#F4EAE1;border:1px solid #E2C4A8;border-radius:999px;font-size:15px;line-height:1.4;color:#6E3A17;max-width:100%}
.mat-promo__tag{flex:0 0 auto;padding:4px 10px;border-radius:999px;background:#B2622D;color:#FFFFFF;font-weight:600;font-size:13px}
.mat-price-group{display:inline-flex;align-items:baseline;gap:10px;flex-wrap:wrap}
.mat-old-price{font-size:16px;color:#7A8277;text-decoration:line-through}
.mat-disc{display:inline-block;padding:2px 8px;border-radius:999px;background:#F4EAE1;border:1px solid #E2C4A8;color:#9B5020;font-size:12px;font-weight:600;align-self:center}
.mat-sep-note{flex-basis:100%;margin:-6px 0 0;font-size:13px;color:#7A8277}
.mat-selected-box__prices{display:inline-flex;align-items:baseline;gap:10px}
@media (max-width:640px){.mat-promo{border-radius:14px;align-items:flex-start}}
</style>

<style>
.nav a.nav__materials{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1px solid #B2622D;border-radius:999px;background:#F4EAE1;color:#9B5020;font-weight:600}
.nav a.nav__materials:hover,.nav a.nav__materials.is-active{background:#B2622D;color:#FFFFFF}
.nav__count{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:#B2622D;color:#FFFFFF;font-size:11px;font-weight:600;line-height:1}
.nav a.nav__materials:hover .nav__count,.nav a.nav__materials.is-active .nav__count{background:#FFFFFF;color:#B2622D}
@media (max-width:1023px){.nav.is-open a.nav__materials{width:auto;margin:8px 0;padding:10px 16px;border-bottom:1px solid #B2622D}}
.hero__materials{display:inline-flex;margin-top:14px;font-weight:600;color:#9B5020;text-decoration:underline;text-underline-offset:4px}
.hero__materials:hover{color:#1E3D2B}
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
      <a href="/materials/" class="nav__materials is-active" aria-current="page">Материалы <span class="nav__count" aria-hidden="true">8</span></a>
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

    <p class="mat-hero__eyebrow">8 готовых материалов для самостоятельной работы</p>
    <h1>Рабочие материалы Terra Nova</h1>
    <p class="mat-hero__sub">Пособия, схема и рабочие инструменты для тех, кто разбирается с землей самостоятельно</p>
    <p class="mat-promo"><span class="mat-promo__tag">-27%</span><span>Новогоднее предложение: скидка 27% на все материалы в честь 2027 года. Цены на странице уже указаны со скидкой</span></p>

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
          <p>Формулы, список проверки участка и проверенные шаблоны документов для ответов администрации, которые можно открыть и применить сегодня же.</p>
        </article>
      </div>
    </div>

    <div class="mat-routes">
      <p class="mat-routes__label">С чего начать под вашу задачу</p>
      <div class="mat-routes__grid">
        <a class="mat-route" href="#bundles" data-select="start-bundle">
          <span class="mat-route__q">Подобрать участок с нуля</span>
          <span class="mat-route__a">Комплект «Старт и подбор»</span>
        </a>
        <a class="mat-route" href="#manuals" data-select="auction-psychology">
          <span class="mat-route__q">Идете на торги или банкротство</span>
          <span class="mat-route__a">«Психология торгов» и «Банкротные торги»</span>
        </a>
        <a class="mat-route" href="#manuals" data-select="refusals-guide">
          <span class="mat-route__q">Пришел отказ администрации</span>
          <span class="mat-route__a">Пособие «Работа с отказами»</span>
        </a>
        <a class="mat-route" href="#bundles" data-select="full-system">
          <span class="mat-route__q">Нужна вся система целиком</span>
          <span class="mat-route__a">Полный комплект со скидкой 27%</span>
        </a>
      </div>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 1: КОМПЛЕКТЫ ===================== -->
<section class="mat-bundles" id="bundles">
  <div class="wrap">
    <div class="mat-sec-head">
      <p class="eyebrow">Выгодные наборы</p>
      <h2>Комплекты материалов</h2>
      <p class="lead">Собрали ключевые пособия, схему и таблицы в два набора, чтобы закрыть задачу целиком. В полном комплекте экономия до 14&nbsp;300&nbsp;₽ от покупки по отдельности без скидки.</p>
    </div>

    <div class="mat-bundle-grid">
      <?php
      $full = $catalog['full-system'] ?? null;
      $start = $catalog['start-bundle'] ?? null;
      ?>
      <?php if ($full): ?>
      <article class="mat-bundle mat-bundle--featured">
        <div class="mat-bundle__top">
          <span class="mat-badge mat-badge--brass"><?= tn_h((string)($full['badge'] ?? 'Выгода 7 000 ₽')) ?></span>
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
          <div class="mat-price-group">
            <span class="mat-price"><?= tn_h(tn_rub((int)$full['price_rub'])) ?></span>
            <?php if (!empty($full['old_price_rub'])): ?>
            <span class="mat-old-price"><?= tn_h(tn_rub((int)$full['old_price_rub'])) ?></span>
            <span class="mat-disc">-27%</span>
            <?php endif; ?>
          </div>
          <?php if (!empty($full['separate_rub'])): ?><p class="mat-sep-note">по отдельности без скидки — <?= tn_h(tn_rub((int)$full['separate_rub'])) ?></p><?php endif; ?>
          <button class="btn btn--primary" type="button" data-buy="full-system">Купить за <?= tn_h(tn_rub((int)$full['price_rub'])) ?></button>
        </div>
      </article>
      <?php endif; ?>

      <?php if ($start): ?>
      <article class="mat-bundle">
        <div class="mat-bundle__top">
          <span class="mat-badge mat-badge--pine"><?= tn_h((string)($start['badge'] ?? 'Выгода 1 500 ₽')) ?></span>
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
          <div class="mat-price-group">
            <span class="mat-price"><?= tn_h(tn_rub((int)$start['price_rub'])) ?></span>
            <?php if (!empty($start['old_price_rub'])): ?>
            <span class="mat-old-price"><?= tn_h(tn_rub((int)$start['old_price_rub'])) ?></span>
            <span class="mat-disc">-27%</span>
            <?php endif; ?>
          </div>
          <?php if (!empty($start['separate_rub'])): ?><p class="mat-sep-note">по отдельности без скидки — <?= tn_h(tn_rub((int)$start['separate_rub'])) ?></p><?php endif; ?>
          <button class="btn btn--outline" type="button" data-buy="start-bundle">Купить за <?= tn_h(tn_rub((int)$start['price_rub'])) ?></button>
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
    <h2>8 готовых материалов</h2>

    <!-- Подсекция 1: СХЕМА (1) -->
    <?php $scheme = $catalog['land-scheme'] ?? null; ?>
    <?php if ($scheme): ?>
    <div class="mat-cat-label" id="scheme">Схема (1)</div>
    <article class="mat-scheme-card">
      <div class="mat-doc-preview">
        <img src="/assets/materials/scheme.webp" width="1100" height="805" loading="lazy" alt="Полная схема работы с землей — 12 блоков стратегий на одном листе">
      </div>
      <div class="mat-scheme-info">
        <h3><?= tn_h((string)$scheme['title']) ?></h3>
        <p class="mat-scheme-info__sub">Все стратегии на одном большом листе, 12 блоков, формат PDF</p>
        <p><?= tn_h((string)$scheme['description']) ?></p>
        <ul class="mat-dark-list">
          <?php foreach ((array)($scheme['inside'] ?? []) as $line): ?>
          <li><?= tn_h((string)$line) ?></li>
          <?php endforeach; ?>
        </ul>
        <div class="mat-card-foot-dark">
          <span class="mat-price-group"><span class="mat-price-light"><?= tn_h(tn_rub((int)$scheme['price_rub'])) ?></span><?php if (!empty($scheme['old_price_rub'])): ?><span class="mat-old-price"><?= tn_h(tn_rub((int)$scheme['old_price_rub'])) ?></span><span class="mat-disc">-27%</span><?php endif; ?></span>
          <button class="btn btn--primary" type="button" data-buy="land-scheme">Купить за <?= tn_h(tn_rub((int)$scheme['price_rub'])) ?></button>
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
          'meta' => '30 страниц, 4 шаблона документов, PDF',
          'img'  => '/assets/materials/otkazy.webp',
          'alt'  => 'Превью страницы пособия «Работа с отказами»',
        ],
        'bankruptcy-auctions' => [
          'meta' => '26 страниц (2 PDF: 21 и 5 стр.), ZIP-архив',
          'img'  => '/assets/materials/bankruptcy.webp',
          'alt'  => 'Превью страницы пособия «Банкротные торги и проверка рисков»',
        ],
        'auction-psychology' => [
          'meta' => 'PDF 17+1 стр. и XLSX на 3 вкладки, ZIP-архив',
          'img'  => '/assets/materials/psychology.webp',
          'alt'  => 'Превью страницы пособия «Психология торгов»',
        ],
      ];
      foreach ($manualOrder as $mCode => $mCfg):
        $m = $catalog[$mCode] ?? null;
        if (!$m) continue;
      ?>
      <article class="mat-manual-card">
        <div class="mat-manual-card__head">
          <div class="mat-sheet">
            <img src="<?= tn_h($mCfg['img']) ?>" width="560" height="792" loading="lazy" alt="<?= tn_h($mCfg['alt']) ?>">
          </div>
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
          <span class="mat-price-group"><span class="mat-price-light"><?= tn_h(tn_rub((int)$m['price_rub'])) ?></span><?php if (!empty($m['old_price_rub'])): ?><span class="mat-old-price"><?= tn_h(tn_rub((int)$m['old_price_rub'])) ?></span><span class="mat-disc">-27%</span><?php endif; ?></span>
          <button class="btn btn--primary btn--sm" type="button" data-buy="<?= tn_h($mCode) ?>">Купить за <?= tn_h(tn_rub((int)$m['price_rub'])) ?></button>
        </div>
      </article>
      <?php endforeach; ?>
    </div>

    <!-- Подсекция 3: РАБОЧИЕ ИНСТРУМЕНТЫ (3) -->
    <div class="mat-cat-label" id="tools">Рабочие инструменты (3)</div>
    <div class="mat-tools-grid">
      <article class="mat-tool-card">
        <div class="mat-tool-card__thumb">
          <img src="/assets/materials/shpar.webp" width="360" height="509" loading="lazy" alt="Шпаргалка по психологии торгов (PDF)">
        </div>
        <div>
          <h3>Шпаргалка по психологии торгов</h3>
          <p>Одностраничный лист PDF для рабочего стола на время аукциона. Помогает вовремя сделать паузу и остановиться ровно на заранее посчитанном лимите.</p>
          <p class="mat-tool-card__note">Входит в набор «Психология торгов» за 1&nbsp;500&nbsp;₽ и в полный комплект</p>
          <button class="mat-tool-card__link" type="button" data-buy="auction-psychology">Выбрать набор за 1&nbsp;500&nbsp;₽</button>
        </div>
      </article>

      <article class="mat-tool-card">
        <div class="mat-tool-card__thumb">
          <img src="/assets/materials/checklist.webp" width="360" height="509" loading="lazy" alt="Список проверки участка (PDF)">
        </div>
        <div>
          <h3>Список проверки участка</h3>
          <p>Одностраничный список PDF для осмотра и проверки земли по 5 блокам: юридическое, градостроительство, физическое состояние, коммуникации, финансы и торги.</p>
          <p class="mat-tool-card__note">Идет бонусом в обоих комплектах</p>
          <button class="mat-tool-card__link" type="button" data-buy="full-system">Выбрать полный комплект</button>
        </div>
      </article>

      <article class="mat-tool-card">
        <div class="mat-tool-card__thumb">
          <img src="/assets/materials/calc.webp" width="360" height="339" loading="lazy" alt="Калькулятор предельной цены на торгах (XLSX)">
        </div>
        <div>
          <h3>Калькулятор предельной цены</h3>
          <p>Готовая таблица XLSX на 3 вкладки: заполняете выделенные ячейки и сразу видите свой финансовый потолок по сделке с учетом всех скрытых расходов после покупки.</p>
          <p class="mat-tool-card__note">Входит в набор «Психология торгов» за 1&nbsp;500&nbsp;₽ и в полный комплект</p>
          <button class="mat-tool-card__link" type="button" data-buy="auction-psychology">Выбрать набор за 1&nbsp;500&nbsp;₽</button>
        </div>
      </article>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 3: ФОРМА ОПЛАТЫ ===================== -->
<section class="mat-buy" id="buy">
  <div class="wrap">
    <div class="mat-sec-head">
      <p class="eyebrow">Оформление заказа</p>
      <h2>Получить материалы</h2>
      <p class="lead">Выберите позицию, укажите почту и оплатите заказ через ЮKassa. Ссылка на скачивание придет сразу после оплаты.</p>
    </div>

    <div class="mat-buy-grid">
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

          <div class="mat-selected-box" id="selected-box">
            <p class="mat-selected-box__kicker">Выбранный материал</p>
            <div class="mat-selected-box__row">
              <p class="mat-selected-box__title" id="sel-title"><?= tn_h((string)($selectedItem['title'] ?? '')) ?></p>
              <span class="mat-selected-box__prices"><span class="mat-old-price" id="sel-old"><?= !empty($selectedItem['old_price_rub']) ? tn_h(tn_rub((int)$selectedItem['old_price_rub'])) : '' ?></span><span class="mat-selected-box__price" id="sel-price"><?= tn_h(tn_rub((int)($selectedItem['price_rub'] ?? 0))) ?></span></span>
            </div>
            <p class="mat-selected-box__fmt" id="sel-format">Формат: <?= tn_h((string)($selectedItem['format'] ?? '')) ?></p>
          </div>

          <div class="mat-field">
            <label for="guide-select">Изменить выбор</label>
            <select id="guide-select" name="guide" required>
              <?php foreach ($catalog as $code => $g): ?>
              <option value="<?= tn_h($code) ?>" <?= $code === $selected ? 'selected' : '' ?>>
                <?= tn_h((string)$g['title']) ?> — <?= tn_h(tn_rub((int)$g['price_rub'])) ?>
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

      <aside class="mat-info-card">
        <h3>Что вы получаете</h3>
        <ul class="mat-info-list">
          <li><strong>Удобный формат:</strong> отдельные пособия и схема приходят в PDF, а составные наборы и комплекты — в одном ZIP-архиве с файлами PDF и XLSX.</li>
          <li><strong>Быстрая доставка:</strong> сразу после оплаты письмо с личной ссылкой придет с адреса <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a>. Ссылка работает <?= $days ?> дней, скачать можно до <?= $max ?> раз.</li>
          <li><strong>Официальный чек:</strong> оплата проходит через ЮKassa (карта, СБП, SberPay), кассовый чек по 54-ФЗ приходит отдельным письмом.</li>
          <li><strong>Прозрачный возврат:</strong> полный возврат в течение 7 календарных дней до первого скачивания (факт скачивания фиксируется на сервере). Если файл поврежден или не открывается — замена или возврат в течение 30 дней.</li>
        </ul>
        <div class="mat-req-box">
          <strong>Продавец:</strong> ИП Грошева Ольга Николаевна<br>
          ИНН 371501385780, ОГРНИП 326784700130136, УСН (НДС не облагается)<br>
          Почта поддержки: <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a>
        </div>
      </aside>
    </div>
  </div>
</section>

<!-- ===================== БЛОК 4: МОСТИК В УСЛУГИ ===================== -->
<section class="mat-bridge" id="services-bridge">
  <div class="wrap mat-bridge__in">
    <div class="mat-bridge__text">
      <h2>Не хотите разбираться сами и нужен эксперт, который все объяснит?</h2>
      <p>Переходите к услугам: разберем вашу задачу, проверим конкретный участок или пройдем сделку вместе от подбора до записи в реестре.</p>
    </div>
    <div class="mat-bridge__actions">
      <a class="btn btn--primary" href="/#uslugi">Перейти к услугам</a>
      <a class="btn btn--outline" href="/#zayavka">Обсудить задачу</a>
    </div>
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
      <p class="footer__slogan">Земля — капитал, который остается</p>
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
      <p>Вопросы по материалам и заказам — <a href="mailto:<?= tn_h($contact) ?>"><?= tn_h($contact) ?></a></p>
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

<script src="/assets/js/main.js"></script>
<script>
(function(){
  var items = <?= json_encode($jsCatalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var sel = document.getElementById('guide-select');
  var titleEl = document.getElementById('sel-title');
  var priceEl = document.getElementById('sel-price');
  var oldEl = document.getElementById('sel-old');
  var fmtEl = document.getElementById('sel-format');
  var payBtn = document.getElementById('pay-btn');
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
    });
  });
})();
</script>
</body>
</html>
