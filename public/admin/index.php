<?php
// Админка Terra Nova: вход по паролю, заявки, подписчики бесплатных PDF, выгрузка CSV, удаление (152-ФЗ).
declare(strict_types=1);
require __DIR__ . '/../api/_db.php';

session_start();
$cfg = tn_config();

function h(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function tn_admin_free_titles(): array {
    return [
        'karta-proverki'       => 'Карта проверки участка',
        'zemlya-bez-torgov'    => 'Земля у государства без торгов от 2 500 ₽: короткий маршрут',
        '7-krasnyh-flagov'     => '7 красных флагов на участке, из-за которых лучше пройти мимо',
        'slovar-sokrashcheniy' => 'Словарь земельных сокращений на одном листе',
        '5-shagov-torgi'       => '5 шагов перед первыми торгами на torgi.gov.ru',
        'chek-list-proverki'   => 'Чек-лист проверки участка',
    ];
}

function tn_admin_format_msk(string $raw): string {
    $raw = trim($raw);
    if ($raw === '') return '';
    try {
        $dt = new DateTimeImmutable($raw);
        return $dt->setTimezone(new DateTimeZone('Europe/Moscow'))->format('Y-m-d H:i');
    } catch (Throwable $e) {
        return $raw;
    }
}

function tn_admin_load_subscribers(array $cfg): array {
    $titles = tn_admin_free_titles();
    $rows = [];
    $sourceLabel = 'db';

    try {
        $db = tn_db();
        $sql = 'SELECT p.id AS person_id, p.created_at, p.contact_email AS email, p.name, p.source,
                       (SELECT c.given FROM consents c WHERE c.person_id = p.id AND c.purpose = "processing" ORDER BY c.id DESC LIMIT 1) AS pdn_given,
                       (SELECT c.doc_version FROM consents c WHERE c.person_id = p.id AND c.purpose = "processing" ORDER BY c.id DESC LIMIT 1) AS pdn_version,
                       (SELECT c.given FROM consents c WHERE c.person_id = p.id AND c.purpose = "marketing" ORDER BY c.id DESC LIMIT 1) AS mkt_given
                FROM people p
                WHERE p.source LIKE "free:%"
                ORDER BY p.id DESC';
        $dbRows = $db->query($sql)->fetchAll();
        foreach ($dbRows as $r) {
            $slug = substr((string)$r['source'], 5);
            $rows[] = [
                'person_id'   => (int)$r['person_id'],
                'date_msk'    => tn_admin_format_msk((string)$r['created_at']),
                'email'       => (string)$r['email'],
                'name'        => (string)$r['name'],
                'slug'        => $slug,
                'material'    => $titles[$slug] ?? $slug,
                'pdn_given'   => ((int)($r['pdn_given'] ?? 1)) === 1,
                'pdn_version' => (string)($r['pdn_version'] ?: TN_CONSENT_VERSION),
                'mkt_given'   => ((int)($r['mkt_given'] ?? 0)) === 1,
            ];
        }
    } catch (Throwable $e) {
        $sourceLabel = 'jsonl';
    }

    // Fallback на резервный JSONL, если БД пуста или временно недоступна
    if (empty($rows)) {
        $candidates = [];
        if (!empty($cfg['free_leads_log'])) {
            $candidates[] = (string)$cfg['free_leads_log'];
        }
        $candidates[] = '/opt/terranova-data/free-leads.jsonl';
        $candidates[] = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'terranova-free-leads.jsonl';

        foreach ($candidates as $path) {
            if (!is_file($path) || !is_readable($path)) continue;
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines) || empty($lines)) continue;
            $sourceLabel = 'jsonl';
            foreach (array_reverse($lines) as $line) {
                $rec = json_decode($line, true);
                if (!is_array($rec)) continue;
                $slug = (string)($rec['slug'] ?? '');
                $rows[] = [
                    'person_id'   => 0,
                    'date_msk'    => tn_admin_format_msk((string)($rec['at_msk'] ?? '')),
                    'email'       => (string)($rec['email'] ?? ''),
                    'name'        => (string)($rec['name'] ?? ''),
                    'slug'        => $slug,
                    'material'    => $titles[$slug] ?? $slug,
                    'pdn_given'   => !empty($rec['pdn_consent']),
                    'pdn_version' => (string)($rec['consent_version'] ?? TN_CONSENT_VERSION),
                    'mkt_given'   => !empty($rec['marketing_consent']),
                ];
            }
            break;
        }
    }

    return ['rows' => $rows, 'source' => $sourceLabel];
}

function tn_admin_filter_subscribers(array $rows, string $mkt): array {
    if ($mkt === 'yes') {
        return array_values(array_filter($rows, static fn(array $r): bool => $r['mkt_given'] === true));
    }
    if ($mkt === 'no') {
        return array_values(array_filter($rows, static fn(array $r): bool => $r['mkt_given'] === false));
    }
    return $rows;
}

// --- CSRF ---
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
function csrf_ok(): bool {
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

// --- Выход ---
if (isset($_GET['logout'])) {
    tn_log('admin_logout', '');
    session_destroy();
    header('Location: /admin/');
    exit;
}

// --- Вход ---
$loginError = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['password']) && !isset($_SESSION['auth'])) {
    if (password_verify((string)$_POST['password'], $cfg['admin_hash'])) {
        $_SESSION['auth'] = true;
        session_regenerate_id(true);
        tn_log('admin_login', 'ok');
        header('Location: /admin/');
        exit;
    } else {
        $loginError = 'Неверный пароль';
        tn_log('admin_login', 'fail');
    }
}

$authed = !empty($_SESSION['auth']);
$tab = (string)($_GET['tab'] ?? 'apps');
if (!in_array($tab, ['apps', 'subscribers'], true)) {
    $tab = 'apps';
}
$mktFilter = (string)($_GET['mkt'] ?? 'all');
if (!in_array($mktFilter, ['all', 'yes', 'no'], true)) {
    $mktFilter = 'all';
}

// --- Экспорт CSV для Excel (UTF-8 с BOM, разделитель ";") ---
if ($authed && $tab === 'subscribers' && ($_GET['export'] ?? '') === 'csv') {
    $loaded = tn_admin_load_subscribers($cfg);
    $filtered = tn_admin_filter_subscribers($loaded['rows'], $mktFilter);

    $dateTag = (new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    $suffix = $mktFilter === 'yes' ? '-mkt-yes' : ($mktFilter === 'no' ? '-mkt-no' : '');
    $filename = "terranova-subscribers-{$dateTag}{$suffix}.csv";

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');

    $out = fopen('php://output', 'w');
    if ($out !== false) {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Дата (MSK)',
            'E-mail',
            'Имя',
            'Запрошенный материал',
            'Согласие ПДн (152-ФЗ)',
            'Версия согласия',
            'Рассылка (38-ФЗ)',
        ], ';');
        foreach ($filtered as $r) {
            fputcsv($out, [
                $r['date_msk'],
                $r['email'],
                $r['name'],
                $r['material'],
                $r['pdn_given'] ? 'Да' : 'Нет',
                $r['pdn_version'],
                $r['mkt_given'] ? 'Да' : 'Нет',
            ], ';');
        }
        fclose($out);
    }
    tn_log('admin_csv_export', 'subscribers mkt=' . $mktFilter . ' count=' . count($filtered));
    exit;
}

// --- Действия (только для авторизованных) ---
if ($authed && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && csrf_ok()) {
    $db = tn_db();
    $redirectTab = (string)($_POST['return_tab'] ?? 'apps');
    if (!in_array($redirectTab, ['apps', 'subscribers'], true)) {
        $redirectTab = 'apps';
    }
    if (($_POST['action'] ?? '') === 'status' && isset($_POST['app_id'], $_POST['status'])) {
        $allowed = ['new','contacted','in_work','declined','done'];
        if (in_array($_POST['status'], $allowed, true)) {
            $st = $db->prepare('UPDATE applications SET status=? WHERE id=?');
            $st->execute([$_POST['status'], (int)$_POST['app_id']]);
            tn_log('status_change', 'app#' . (int)$_POST['app_id'] . ' -> ' . $_POST['status']);
        }
    }
    if (($_POST['action'] ?? '') === 'delete' && isset($_POST['person_id'])) {
        // Удаление персональных данных по запросу субъекта (152-ФЗ)
        $pid = (int)$_POST['person_id'];
        $db->prepare('DELETE FROM consents WHERE person_id=?')->execute([$pid]);
        $db->prepare('DELETE FROM applications WHERE person_id=?')->execute([$pid]);
        $db->prepare('DELETE FROM people WHERE id=?')->execute([$pid]);
        tn_log('dsr_delete', 'person#' . $pid);
    }
    header('Location: /admin/' . ($redirectTab === 'subscribers' ? '?tab=subscribers' : ''));
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
?><!DOCTYPE html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Админка, Terra Nova</title>
<style>
  body{font:15px/1.5 -apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#F4F3EE;color:#1B221C}
  .wrap{max-width:1180px;margin:0 auto;padding:24px}
  h1{font-size:22px;margin:0}
  .top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;border-bottom:1px solid #D2D6C9;padding-bottom:12px;margin-bottom:20px}
  .tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:20px}
  .tab{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border-radius:999px;border:1px solid #D2D6C9;background:#fff;color:#1B221C;text-decoration:none;font-weight:600;font-size:14px}
  .tab:hover{border-color:#1E3D2B}
  .tab.is-active{background:#1E3D2B;border-color:#1E3D2B;color:#fff}
  a{color:#2C6382}
  .card{background:#fff;border:1px solid #D2D6C9;border-radius:12px;padding:16px;margin-bottom:14px}
  .meta{color:#5C6659;font-size:13px}
  .row{display:flex;flex-wrap:wrap;gap:8px 24px;margin:8px 0;align-items:center}
  .row b{font-weight:600}
  .st{display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;background:#E7EFE2}
  .st.new{background:#F2E2D0}
  form.inline{display:inline}
  select,button,input{font:inherit;padding:8px 12px;border:1px solid #D2D6C9;border-radius:8px;background:#fff}
  button{cursor:pointer;background:#2C6382;color:#fff;border-color:#2C6382}
  button.danger{background:#9E3B26;border-color:#9E3B26}
  button.sm{padding:5px 10px;font-size:12px}
  .btn-export{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:8px;background:#B2622D;color:#fff;text-decoration:none;font-weight:600;font-size:14px}
  .btn-export:hover{background:#944F22}
  .login{max-width:360px;margin:80px auto;background:#fff;border:1px solid #D2D6C9;border-radius:12px;padding:28px}
  .err{color:#9E3B26;font-size:14px;margin-top:8px}
  .empty{color:#5C6659;padding:40px;text-align:center;background:#fff;border:1px solid #D2D6C9;border-radius:12px}
  .dash{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-bottom:24px}
  .stat{background:#fff;border:1px solid #D2D6C9;border-radius:12px;padding:16px}
  .stat b{display:block;font-size:28px;line-height:1;color:#1E3D2B}
  .stat.accent b{color:#B2622D}
  .stat.warn b{color:#9E2B20}
  .stat span{display:block;font-size:12px;color:#5C6659;margin-top:6px;text-transform:uppercase;letter-spacing:.04em}
  .dash-sub{color:#5C6659;font-size:13px;margin:-12px 0 20px}
  .toolbar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}
  .filters{display:flex;flex-wrap:wrap;gap:8px}
  .flt{display:inline-flex;align-items:center;padding:7px 13px;border-radius:999px;border:1px solid #D2D6C9;background:#fff;color:#1B221C;text-decoration:none;font-size:13px;font-weight:500}
  .flt:hover{border-color:#2C6382}
  .flt.is-active{background:#2C6382;border-color:#2C6382;color:#fff}
  .tbl-wrap{background:#fff;border:1px solid #D2D6C9;border-radius:12px;overflow-x:auto}
  table.sub-tbl{width:100%;border-collapse:collapse;font-size:14px}
  table.sub-tbl th,table.sub-tbl td{padding:11px 14px;text-align:left;border-bottom:1px solid #E8EAE2;vertical-align:middle}
  table.sub-tbl th{background:#F8F7F2;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#5C6659;white-space:nowrap}
  table.sub-tbl tr:last-child td{border-bottom:none}
  .badge{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}
  .badge-pdn{background:#E8EFE6;color:#1E3D2B;border:1px solid #C5D8C1}
  .badge-yes{background:#E4F2E7;color:#1B5E32;border:1px solid #A8D5B5}
  .badge-no{background:#FCEAE8;color:#9E2B20;border:1px solid #E8A9A2}
</style></head><body>
<div class="wrap">
<?php if (!$authed): ?>
  <form class="login" method="post">
    <h1>Вход в админку</h1>
    <p class="meta">Terra Nova: заявки и подписчики</p>
    <input type="password" name="password" placeholder="Пароль" style="width:100%;margin:12px 0;box-sizing:border-box" autofocus required>
    <button type="submit" style="width:100%">Войти</button>
    <?php if ($loginError): ?><p class="err"><?= h($loginError) ?></p><?php endif; ?>
  </form>
<?php else:
  $csrf = h($_SESSION['csrf']);
?>
  <div class="top">
    <h1>Дашборд Terra Nova</h1>
    <a href="/admin/?logout=1">Выйти</a>
  </div>

  <nav class="tabs" aria-label="Разделы админки">
    <a class="tab <?= $tab === 'apps' ? 'is-active' : '' ?>" href="/admin/?tab=apps">Заявки</a>
    <a class="tab <?= $tab === 'subscribers' ? 'is-active' : '' ?>" href="/admin/?tab=subscribers">Подписчики (PDF)</a>
  </nav>

  <?php if ($tab === 'apps'):
    $db = tn_db();
    $apps = $db->query(
      'SELECT a.id app_id, a.goals, a.region, a.message, a.status, a.created_at,
              p.id person_id, p.name, p.contact_phone, p.contact_telegram, p.contact_email,
              (SELECT given FROM consents c WHERE c.person_id=p.id AND c.purpose="marketing" ORDER BY c.id DESC LIMIT 1) mail
       FROM applications a JOIN people p ON p.id=a.person_id
       ORDER BY a.id DESC'
    )->fetchAll();
    $labels = ['new'=>'Новая','contacted'=>'Связались','in_work'=>'В работе','declined'=>'Отказ','done'=>'Готово'];

    $total = count($apps);
    $by = ['new'=>0,'contacted'=>0,'in_work'=>0,'declined'=>0,'done'=>0];
    $today = 0; $week = 0; $mail = 0;
    $todayStr = date('Y-m-d');
    $weekAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
    foreach ($apps as $a) {
      if (isset($by[$a['status']])) $by[$a['status']]++;
      if (strpos((string)$a['created_at'], $todayStr) === 0) $today++;
      if ($a['created_at'] >= $weekAgo) $week++;
      if ($a['mail']) $mail++;
    }
  ?>
    <div class="dash">
      <div class="stat accent"><b><?= $total ?></b><span>Всего заявок</span></div>
      <div class="stat"><b><?= $today ?></b><span>Сегодня</span></div>
      <div class="stat"><b><?= $week ?></b><span>За 7 дней</span></div>
      <div class="stat"><b><?= $by['new'] ?></b><span>Новые</span></div>
      <div class="stat"><b><?= $by['in_work'] ?></b><span>В работе</span></div>
      <div class="stat"><b><?= $by['done'] ?></b><span>Готово</span></div>
      <div class="stat"><b><?= $by['declined'] ?></b><span>Отказ</span></div>
      <div class="stat"><b><?= $mail ?></b><span>Подписка на рассылку</span></div>
    </div>
    <p class="dash-sub">Ниже показаны все заявки. Статус меняется в выпадающем списке; кнопка «Удалить данные» предназначена для запросов по 152-ФЗ.</p>
    <?php if (!$apps): ?>
      <div class="empty">Пока заявок нет.</div>
    <?php endif; ?>
    <?php foreach ($apps as $a): ?>
      <div class="card">
        <div class="row">
          <span><b>Заявка № <?= (int)$a['app_id'] ?></b></span>
          <span class="st <?= h($a['status']) ?>"><?= h($labels[$a['status']] ?? $a['status']) ?></span>
          <span class="meta"><?= h($a['created_at']) ?></span>
        </div>
        <div class="row">
          <span><b>Имя:</b> <?= h($a['name']) ?></span>
          <?php if ($a['contact_phone']): ?><span><b>Телефон:</b> <?= h($a['contact_phone']) ?></span><?php endif; ?>
          <?php if ($a['contact_telegram']): ?><span><b>Telegram:</b> <?= h($a['contact_telegram']) ?></span><?php endif; ?>
          <?php if ($a['contact_email']): ?><span><b>E-mail:</b> <?= h($a['contact_email']) ?></span><?php endif; ?>
        </div>
        <div class="row">
          <?php if ($a['goals']): ?><span><b>Цели:</b> <?= h($a['goals']) ?></span><?php endif; ?>
          <?php if ($a['region']): ?><span><b>Регион и бюджет:</b> <?= h($a['region']) ?></span><?php endif; ?>
          <span class="meta">Рассылка: <?= $a['mail'] ? 'Да' : 'Нет' ?></span>
        </div>
        <?php if ($a['message']): ?><div class="row"><span><b>Сообщение:</b> <?= nl2br(h($a['message'])) ?></span></div><?php endif; ?>
        <div class="row">
          <form class="inline" method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="return_tab" value="apps">
            <input type="hidden" name="app_id" value="<?= (int)$a['app_id'] ?>">
            <select name="status" onchange="this.form.submit()">
              <?php foreach ($labels as $k=>$v): ?>
                <option value="<?= $k ?>" <?= $a['status']===$k?'selected':'' ?>><?= $v ?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <form class="inline" method="post" onsubmit="return confirm('Удалить данные этого человека безвозвратно? (запрос по 152-ФЗ)')">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="return_tab" value="apps">
            <input type="hidden" name="person_id" value="<?= (int)$a['person_id'] ?>">
            <button class="danger" type="submit">Удалить данные</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>

  <?php else:
    $loaded = tn_admin_load_subscribers($cfg);
    $allSubs = $loaded['rows'];
    $subSource = $loaded['source'];
    $filteredSubs = tn_admin_filter_subscribers($allSubs, $mktFilter);

    $totalSubs = count($allSubs);
    $mktYesCount = 0;
    $mktNoCount = 0;
    $uniqueEmails = [];
    foreach ($allSubs as $s) {
      if ($s['mkt_given']) $mktYesCount++; else $mktNoCount++;
      if ($s['email'] !== '') $uniqueEmails[strtolower($s['email'])] = true;
    }
  ?>
    <div class="dash">
      <div class="stat accent"><b><?= $totalSubs ?></b><span>Всего запросов PDF</span></div>
      <div class="stat"><b><?= count($uniqueEmails) ?></b><span>Уникальных e-mail</span></div>
      <div class="stat"><b><?= $mktYesCount ?></b><span>Рассылка (38-ФЗ: Да)</span></div>
      <div class="stat warn"><b><?= $mktNoCount ?></b><span>Без рассылки (38-ФЗ: Нет)</span></div>
    </div>
    <p class="dash-sub">
      Источник: <?= $subSource === 'db' ? 'база данных MariaDB' : 'резервный журнал JSONL' ?>.
      Красная метка «Нет» в столбце «Рассылка (38-ФЗ)» означает, что человек отказался от рекламных писем.
    </p>

    <div class="toolbar">
      <div class="filters">
        <a class="flt <?= $mktFilter === 'all' ? 'is-active' : '' ?>" href="/admin/?tab=subscribers&amp;mkt=all">Все (<?= $totalSubs ?>)</a>
        <a class="flt <?= $mktFilter === 'yes' ? 'is-active' : '' ?>" href="/admin/?tab=subscribers&amp;mkt=yes">Разрешили рассылку (38-ФЗ: Да, <?= $mktYesCount ?>)</a>
        <a class="flt <?= $mktFilter === 'no' ? 'is-active' : '' ?>" href="/admin/?tab=subscribers&amp;mkt=no">Без рассылки (38-ФЗ: Нет, <?= $mktNoCount ?>)</a>
      </div>
      <a class="btn-export" href="/admin/?tab=subscribers&amp;mkt=<?= h($mktFilter) ?>&amp;export=csv">Скачать CSV для Excel</a>
    </div>

    <?php if (!$filteredSubs): ?>
      <div class="empty">По выбранному фильтру записей пока нет.</div>
    <?php else: ?>
      <div class="tbl-wrap">
        <table class="sub-tbl">
          <thead>
            <tr>
              <th>Дата (MSK)</th>
              <th>E-mail</th>
              <th>Имя</th>
              <th>Запрошенный материал</th>
              <th>Согласие ПДн (152-ФЗ)</th>
              <th>Рассылка (38-ФЗ)</th>
              <?php if ($subSource === 'db'): ?><th>Действие</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($filteredSubs as $s): ?>
              <tr>
                <td style="white-space:nowrap"><?= h($s['date_msk']) ?></td>
                <td><b><?= h($s['email']) ?></b></td>
                <td><?= $s['name'] !== '' ? h($s['name']) : '<span class="meta">не указано</span>' ?></td>
                <td><?= h($s['material']) ?></td>
                <td><span class="badge badge-pdn">Да (v. <?= h($s['pdn_version']) ?>)</span></td>
                <td>
                  <?php if ($s['mkt_given']): ?>
                    <span class="badge badge-yes">Да</span>
                  <?php else: ?>
                    <span class="badge badge-no">Нет</span>
                  <?php endif; ?>
                </td>
                <?php if ($subSource === 'db'): ?>
                  <td>
                    <form class="inline" method="post" onsubmit="return confirm('Удалить данные этого подписчика безвозвратно? (запрос по 152-ФЗ)')">
                      <input type="hidden" name="csrf" value="<?= $csrf ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="return_tab" value="subscribers">
                      <input type="hidden" name="person_id" value="<?= (int)$s['person_id'] ?>">
                      <button class="danger sm" type="submit">Удалить</button>
                    </form>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
</div></body></html>
