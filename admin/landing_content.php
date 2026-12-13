<?php
session_start();
require_once '../includes/db.php';
requireAdminLogin(); // before ANY handling below
require_once '../includes/landing_helpers.php';

$page_title = 'Landing Page Content';
$active_nav = 'landing';

$success  = '';
$error    = '';
$colors   = ['red', 'blue', 'orange', 'green', 'purple', 'teal'];
$sections = ['about', 'features', 'services', 'news', 'hotlines'];

// Message saved before the redirect (so refreshing the page never re-submits a form)
if (!empty($_SESSION['lc_flash'])) {
    $success = (string)$_SESSION['lc_flash'];
    unset($_SESSION['lc_flash']);
}

// ---------- small input helpers ----------
function in_str(string $k, int $max = 255): string {
    return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
}
function in_icon(string $k, string $default): string {
    $v = trim((string)($_POST[$k] ?? ''));
    return preg_match('/^fa-[a-z0-9-]{2,40}$/', $v) ? $v : $default;
}
function url_ok(string $v): bool {
    return $v === '' || (bool)preg_match('#^https?://#i', $v);
}
// which section to return to after saving
function in_back(array $sections): string {
    $b = (string)($_POST['back'] ?? 'about');
    return in_array($b, $sections, true) ? $b : 'about';
}

// ---------- handlers ----------
$action = $_POST['action'] ?? '';
$back   = in_back($sections);

if ($action !== '') {
    try {
        switch ($action) {

            case 'save_settings':
                $st = $conn->prepare("UPDATE site_setting SET setting_value = ? WHERE setting_key = ?");
                foreach (($_POST['s'] ?? []) as $k => $v) {
                    $k = (string)$k;
                    $v = trim((string)$v);
                    if (substr($k, -6) === '_photo' && !url_ok($v)) {
                        $error = 'Photo links must start with http:// or https://';
                        continue;
                    }
                    $st->bind_param('ss', $v, $k);
                    $st->execute();
                }
                if (!$error) $success = 'Details saved.';
                break;

            case 'office_save':
                $id    = (int)($_POST['id'] ?? 0);
                $f     = [
                    in_str('service_title', 120), in_str('service_desc', 400), in_icon('service_icon', 'fa-building'),
                    in_str('hotline_label', 40),  in_str('hotline_name', 100), in_icon('hotline_icon', 'fa-phone'),
                    in_array($_POST['hotline_color'] ?? '', $colors, true) ? $_POST['hotline_color'] : 'blue',
                    in_str('phone', 40), in_str('phone2', 40), in_str('email', 120),
                ];
                $showS = isset($_POST['show_in_services']) ? 1 : 0;
                $showH = isset($_POST['show_in_hotlines']) ? 1 : 0;
                $sort  = (int)($_POST['sort_order'] ?? 100);

                if ($f[0] === '' && $f[4] === '') {
                    $error = 'Enter a service title or a hotline name.';
                } elseif ($showS && $f[0] === '') {
                    $error = 'This office is set to show in Services, so it needs a service title (or untick "Show in Services").';
                } elseif ($showH && $f[4] === '') {
                    $error = 'This office is set to show in Hotlines, so it needs a hotline name (or untick "Show in Hotlines").';
                } elseif ($f[9] !== '' && !filter_var($f[9], FILTER_VALIDATE_EMAIL)) {
                    $error = 'That email address is not valid.';
                } elseif ($id > 0) {
                    $st = $conn->prepare("UPDATE landing_office SET service_title=?, service_desc=?, service_icon=?, hotline_label=?, hotline_name=?, hotline_icon=?, hotline_color=?, phone=?, phone2=?, email=?, show_in_services=?, show_in_hotlines=?, sort_order=? WHERE id=?");
                    $st->bind_param('ssssssssssiiii', ...array_merge($f, [$showS, $showH, $sort, $id]));
                    $st->execute();
                    $success = 'Office updated.';
                } else {
                    $code = 'office_' . substr(md5(uniqid('', true)), 0, 8);
                    $st = $conn->prepare("INSERT INTO landing_office (code, service_title, service_desc, service_icon, hotline_label, hotline_name, hotline_icon, hotline_color, phone, phone2, email, show_in_services, show_in_hotlines, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                    $st->bind_param('sssssssssssiii', ...array_merge([$code], $f, [$showS, $showH, $sort]));
                    $st->execute();
                    $success = 'Office added.';
                }
                break;

            case 'office_delete':
                $id = (int)($_POST['id'] ?? 0);
                $st = $conn->prepare("DELETE FROM landing_office WHERE id = ?");
                $st->bind_param('i', $id);
                $st->execute();
                $success = 'Office deleted.';
                break;

            case 'staff_save':
                $id = (int)($_POST['id'] ?? 0);
                $name = in_str('name', 100); $role = in_str('role', 80);
                $photo = in_str('photo_url', 500); $sort = (int)($_POST['sort_order'] ?? 100);
                if ($name === '') {
                    $error = 'Staff name is required.';
                } elseif (!url_ok($photo)) {
                    $error = 'Photo link must start with http:// or https://';
                } elseif ($id > 0) {
                    $st = $conn->prepare("UPDATE landing_staff SET name=?, role=?, photo_url=?, sort_order=? WHERE id=?");
                    $st->bind_param('sssii', $name, $role, $photo, $sort, $id);
                    $st->execute();
                    $success = 'Staff updated.';
                } else {
                    $st = $conn->prepare("INSERT INTO landing_staff (name, role, photo_url, sort_order) VALUES (?,?,?,?)");
                    $st->bind_param('sssi', $name, $role, $photo, $sort);
                    $st->execute();
                    $success = 'Staff added.';
                }
                break;

            case 'staff_delete':
                $id = (int)($_POST['id'] ?? 0);
                $st = $conn->prepare("DELETE FROM landing_staff WHERE id = ?");
                $st->bind_param('i', $id);
                $st->execute();
                $success = 'Staff removed.';
                break;

            case 'news_save':
                $id = (int)($_POST['id'] ?? 0);
                $tag = in_str('tag', 60); $title = in_str('title', 200);
                $excerpt = mb_substr(trim((string)($_POST['excerpt'] ?? '')), 0, 2000);
                $img = in_str('image_url', 500); $date = in_str('news_date', 40);
                $feat = isset($_POST['is_featured']) ? 1 : 0; $sort = (int)($_POST['sort_order'] ?? 100);
                if ($title === '') {
                    $error = 'News title is required.';
                } elseif (!url_ok($img)) {
                    $error = 'Image link must start with http:// or https://';
                } else {
                    if ($id > 0) {
                        $st = $conn->prepare("UPDATE landing_news SET tag=?, title=?, excerpt=?, image_url=?, news_date=?, is_featured=?, sort_order=? WHERE id=?");
                        $st->bind_param('sssssiii', $tag, $title, $excerpt, $img, $date, $feat, $sort, $id);
                        $st->execute();
                    } else {
                        $st = $conn->prepare("INSERT INTO landing_news (tag, title, excerpt, image_url, news_date, is_featured, sort_order) VALUES (?,?,?,?,?,?,?)");
                        $st->bind_param('sssssii', $tag, $title, $excerpt, $img, $date, $feat, $sort);
                        $st->execute();
                        $id = (int)$conn->insert_id;
                    }
                    if ($feat) { // only one featured story at a time
                        $o = $conn->prepare("UPDATE landing_news SET is_featured = 0 WHERE id <> ?");
                        $o->bind_param('i', $id);
                        $o->execute();
                    }
                    $success = 'News saved.';
                }
                break;

            case 'news_delete':
                $id = (int)($_POST['id'] ?? 0);
                $st = $conn->prepare("DELETE FROM landing_news WHERE id = ?");
                $st->bind_param('i', $id);
                $st->execute();
                $success = 'News deleted.';
                break;
        }

        // Success: remember the message and return to the same section (no re-submit on refresh)
        if ($success !== '' && $error === '') {
            $_SESSION['lc_flash'] = $success;
            header('Location: ' . basename($_SERVER['PHP_SELF']) . '#' . $back);
            exit;
        }
    } catch (Throwable $e) {
        error_log('landing_content: ' . $e->getMessage());
        $success = '';
        $error = 'Could not save. Did you run migrations/add_landing_content.sql on this database? If you did, a duplicate name or title may be the cause.';
    }
}

// ---------- data for the page (after handlers, so it shows the latest) ----------
$settingRows = landing_rows("SELECT * FROM site_setting ORDER BY sort_order, setting_key");
$byKey = [];
foreach ($settingRows as $r) $byKey[$r['setting_key']] = $r;

$offices = landing_rows("SELECT * FROM landing_office ORDER BY sort_order, id");
$staff   = landing_rows("SELECT * FROM landing_staff ORDER BY sort_order, id");
$news    = landing_rows("SELECT * FROM landing_news ORDER BY sort_order, id");

$svcOffices    = array_filter($offices, fn($o) => !empty($o['show_in_services']));
$hotOffices    = array_filter($offices, fn($o) => !empty($o['show_in_hotlines']));
$hiddenOffices = array_filter($offices, fn($o) => empty($o['show_in_services']) && empty($o['show_in_hotlines']));

// every setting key that has a home in a section below; anything else lands in "Other details"
$assignedKeys = [
    'mayor_name', 'mayor_title', 'mayor_photo', 'mayor_message',
    'menro_head_name', 'menro_head_title', 'menro_head_photo',
    'menro_hours', 'menro_vision', 'menro_mission',
    'contacts_as_of', 'vice_mayor_phone', 'admin_office_phone', 'hall_email', 'hall_address',
];
$otherKeys = [];
foreach ($byKey as $k => $r) if (!in_array($k, $assignedKeys, true)) $otherKeys[] = $k;

// ---------- layout helpers ----------
function lc_section_open(string $id, string $title, string $where): void {
    echo '<div class="card lc-section" id="' . h($id) . '">';
    echo '<div class="card-header"><h2>' . h($title) . '</h2></div>';
    echo '<div class="card-body" style="padding:20px;">';
    echo '<p class="lc-where"><i class="fa-solid fa-location-dot"></i> On the landing page: ' . h($where) . '</p>';
}
function lc_section_close(): void {
    echo '<p style="text-align:right;margin-top:6px;"><a href="#lc-top" class="lc-top">&uarr; Back to top</a></p>';
    echo '</div></div>';
}

// a titled group inside a section. $tagKey: now | sometimes | rare
function lc_block(string $title, string $tagKey, callable $body, bool $collapsed = false, string $hint = ''): void {
    $tags = ['now' => 'Update when it changes', 'sometimes' => 'Occasionally', 'rare' => 'Rarely changed'];
    $tag  = '<span class="lc-tag ' . h($tagKey) . '">' . h($tags[$tagKey] ?? '') . '</span>';
    if ($collapsed) {
        echo '<details class="lc-block"><summary><span class="lc-block-title">' . h($title) . '</span>' . $tag . '</summary><div class="lc-block-body">';
    } else {
        echo '<div class="lc-block"><div class="lc-block-head"><span class="lc-block-title">' . h($title) . '</span>' . $tag . '</div><div class="lc-block-body">';
    }
    if ($hint !== '') echo '<p class="lc-hint">' . h($hint) . '</p>';
    $body();
    echo $collapsed ? '</div></details>' : '</div></div>';
}

// ---------- settings (site_setting) form pieces ----------
function setting_field(array $r): void {
    $k    = (string)$r['setting_key'];
    $name = 's[' . h($k) . ']';
    $isTa = ($r['input_type'] ?? '') === 'textarea';
    ?>
    <div class="form-group" <?= $isTa ? 'style="grid-column:1/-1;"' : '' ?>>
      <label><?= h($r['label']) ?></label>
      <?php if ($isTa): ?>
        <textarea class="form-control" name="<?= $name ?>"><?= h($r['setting_value']) ?></textarea>
        <?php if ($k === 'menro_mission'): ?><small class="lc-hint">One mission item per line.</small><?php endif; ?>
      <?php else: ?>
        <input class="form-control" name="<?= $name ?>" value="<?= h($r['setting_value']) ?>"<?= $k === 'contacts_as_of' ? ' id="lc-asof" placeholder="e.g. December 13, 2026"' : '' ?>>
        <?php if ($k === 'contacts_as_of'): ?>
          <button type="button" class="btn btn-sm" style="margin-top:6px;"
            onclick="document.getElementById('lc-asof').value = new Date().toLocaleDateString('en-US', {month:'long', day:'numeric', year:'numeric'});">Set to today</button>
        <?php endif; ?>
      <?php endif; ?>
    </div>
    <?php
}

// one save button for the listed keys; $rareKeys sit in a folded "Rarely changed" area inside the same form
function settings_form(array $keys, array $rareKeys, array $byKey, string $back, string $btn = 'Save'): void {
    $main = []; $rare = [];
    foreach ($keys as $k)     if (isset($byKey[$k])) $main[] = $byKey[$k];
    foreach ($rareKeys as $k) if (isset($byKey[$k])) $rare[] = $byKey[$k];
    if (!$main && !$rare) {
        echo '<p style="color:#c62828;font-weight:700;">These settings were not found. Run migrations/add_landing_content.sql on this database first.</p>';
        return;
    }
    ?>
    <form method="POST">
      <input type="hidden" name="action" value="save_settings">
      <input type="hidden" name="back" value="<?= h($back) ?>">
      <?php if ($main): ?>
        <div class="lc-grid"><?php foreach ($main as $r) setting_field($r); ?></div>
      <?php endif; ?>
      <?php if ($rare): ?>
        <details class="lc-rare">
          <summary>Rarely changed</summary>
          <div class="lc-grid" style="margin-top:10px;"><?php foreach ($rare as $r) setting_field($r); ?></div>
        </details>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary" style="margin-top:8px;"><?= h($btn) ?></button>
    </form>
    <?php
}

// ---------- office rows (Services + Hotlines share the same records) ----------
function office_item(array $o, string $ctx): void {
    $svc = (string)$o['service_title'];
    $hot = (string)$o['hotline_name'];
    $title = $ctx === 'hotlines' ? ($hot !== '' ? $hot : $svc) : ($svc !== '' ? $svc : $hot);
    ?>
    <details class="lc-item">
      <summary>
        <?= h($title) ?>
        <span style="font-weight:600;color:#777;"><?= h($o['phone']) ?></span>
        <?php if (!empty($o['show_in_services'])): ?><span class="lc-pill">Services</span><?php endif; ?>
        <?php if (!empty($o['show_in_hotlines'])): ?><span class="lc-pill h">Hotlines</span><?php endif; ?>
        <?php if (empty($o['show_in_services']) && empty($o['show_in_hotlines'])): ?><span class="lc-pill off">Hidden</span><?php endif; ?>
      </summary>
      <?php office_form($o, $ctx); ?>
    </details>
    <?php
}

function office_form(array $o, string $ctx): void {
    global $colors;
    $id = (int)($o['id'] ?? 0);
    $v  = fn($k, $d = '') => h($o[$k] ?? $d);
    $chkS = $id === 0 ? ($ctx === 'services') : !empty($o['show_in_services']);
    $chkH = $id === 0 ? ($ctx === 'hotlines') : !empty($o['show_in_hotlines']);
    ?>
    <form method="POST" style="margin-top:12px;">
      <input type="hidden" name="action" value="office_save">
      <input type="hidden" name="back" value="<?= h($ctx) ?>">
      <input type="hidden" name="id" value="<?= $id ?>">

      <?php if ($ctx === 'services'): ?>
        <div class="lc-grid">
          <div class="form-group"><label>Service title</label><input class="form-control" name="service_title" maxlength="120" value="<?= $v('service_title') ?>"></div>
          <div class="form-group"><label>Phone</label><input class="form-control" name="phone" maxlength="40" value="<?= $v('phone') ?>"></div>
          <div class="form-group"><label>2nd phone (optional)</label><input class="form-control" name="phone2" maxlength="40" value="<?= $v('phone2') ?>"></div>
          <div class="form-group"><label>Email (optional)</label><input class="form-control" name="email" maxlength="120" value="<?= $v('email') ?>"></div>
        </div>
        <div class="form-group"><label>Service description</label><textarea class="form-control" name="service_desc" maxlength="400" style="min-height:70px;"><?= $v('service_desc') ?></textarea></div>
        <details style="margin-bottom:12px;">
          <summary class="lc-mini">Icon (optional)</summary>
          <div class="lc-grid" style="margin-top:10px;">
            <div class="form-group"><label>Service icon (Font Awesome, e.g. fa-leaf)</label><input class="form-control" name="service_icon" value="<?= $v('service_icon', 'fa-building') ?>"></div>
          </div>
        </details>
        <input type="hidden" name="hotline_name"  value="<?= $v('hotline_name') ?>">
        <input type="hidden" name="hotline_label" value="<?= $v('hotline_label') ?>">
        <input type="hidden" name="hotline_icon"  value="<?= $v('hotline_icon', 'fa-phone') ?>">
        <input type="hidden" name="hotline_color" value="<?= $v('hotline_color', 'blue') ?>">
      <?php else: ?>
        <div class="lc-grid">
          <div class="form-group"><label>Hotline name</label><input class="form-control" name="hotline_name" maxlength="100" value="<?= $v('hotline_name') ?>"></div>
          <div class="form-group"><label>Hotline label (e.g. Emergency)</label><input class="form-control" name="hotline_label" maxlength="40" value="<?= $v('hotline_label') ?>"></div>
          <div class="form-group"><label>Phone</label><input class="form-control" name="phone" maxlength="40" value="<?= $v('phone') ?>"></div>
          <div class="form-group"><label>2nd phone (optional)</label><input class="form-control" name="phone2" maxlength="40" value="<?= $v('phone2') ?>"></div>
          <div class="form-group"><label>Email (optional)</label><input class="form-control" name="email" maxlength="120" value="<?= $v('email') ?>"></div>
        </div>
        <details style="margin-bottom:12px;">
          <summary class="lc-mini">Icon &amp; color (optional)</summary>
          <div class="lc-grid" style="margin-top:10px;">
            <div class="form-group"><label>Hotline icon (e.g. fa-phone)</label><input class="form-control" name="hotline_icon" value="<?= $v('hotline_icon', 'fa-phone') ?>"></div>
            <div class="form-group"><label>Hotline color</label>
              <select class="form-control" name="hotline_color">
                <?php foreach ($colors as $c): ?><option value="<?= $c ?>" <?= ($o['hotline_color'] ?? 'blue') === $c ? 'selected' : '' ?>><?= ucfirst($c) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
        </details>
        <input type="hidden" name="service_title" value="<?= $v('service_title') ?>">
        <input type="hidden" name="service_desc"  value="<?= $v('service_desc') ?>">
        <input type="hidden" name="service_icon"  value="<?= $v('service_icon', 'fa-building') ?>">
      <?php endif; ?>

      <p class="lc-hint" style="margin-bottom:10px;">Phone and email are shared: changing them here also updates this office in the other section.</p>

      <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap;">
        <label class="radio-label"><input type="checkbox" name="show_in_services" <?= $chkS ? 'checked' : '' ?>> Show in Services</label>
        <label class="radio-label"><input type="checkbox" name="show_in_hotlines" <?= $chkH ? 'checked' : '' ?>> Show in Hotlines</label>
        <label class="radio-label">Order <input type="number" name="sort_order" class="form-control" style="width:80px;" value="<?= (int)($o['sort_order'] ?? 100) ?>"></label>
        <button type="submit" class="btn btn-primary"><?= $id ? 'Save changes' : 'Add office' ?></button>
      </div>
    </form>
    <?php if ($id): ?>
    <form method="POST" style="margin-top:8px;" onsubmit="return confirm('Delete this office? It will disappear from both Services and Hotlines.');">
      <input type="hidden" name="action" value="office_delete"><input type="hidden" name="back" value="<?= h($ctx) ?>"><input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-sm btn-danger">Delete</button>
    </form>
    <?php endif;
}

function news_form(array $n): void {
    $id = (int)($n['id'] ?? 0);
    $v  = fn($k, $d = '') => h($n[$k] ?? $d);
    ?>
    <form method="POST" style="margin-top:12px;">
      <input type="hidden" name="action" value="news_save">
      <input type="hidden" name="back" value="news">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="lc-grid">
        <div class="form-group"><label>Tag (emoji allowed)</label><input class="form-control" name="tag" maxlength="60" value="<?= $v('tag') ?>"></div>
        <div class="form-group"><label>Date (as shown)</label><input class="form-control" name="news_date" maxlength="40" placeholder="e.g. January 30, 2026" value="<?= $v('news_date') ?>"></div>
      </div>
      <div class="form-group"><label>Title <span class="req">*</span></label><input class="form-control" name="title" maxlength="200" required value="<?= $v('title') ?>"></div>
      <div class="form-group"><label>Excerpt (featured story only)</label><textarea class="form-control" name="excerpt" style="min-height:80px;"><?= $v('excerpt') ?></textarea></div>
      <div class="form-group"><label>Image link (featured story only)</label><input class="form-control" name="image_url" maxlength="500" value="<?= $v('image_url') ?>"></div>
      <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap;">
        <label class="radio-label"><input type="checkbox" name="is_featured" <?= !empty($n['is_featured']) ? 'checked' : '' ?>> Featured story (big card)</label>
        <label class="radio-label">Order <input type="number" name="sort_order" class="form-control" style="width:80px;" value="<?= (int)($n['sort_order'] ?? 100) ?>"></label>
        <button type="submit" class="btn btn-primary"><?= $id ? 'Save changes' : 'Add news' ?></button>
      </div>
    </form>
    <?php if ($id): ?>
    <form method="POST" style="margin-top:8px;" onsubmit="return confirm('Delete this news item?');">
      <input type="hidden" name="action" value="news_delete"><input type="hidden" name="back" value="news"><input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn-sm btn-danger">Delete</button>
    </form>
    <?php endif;
}

include '../includes/admin_header.php';
?>
<style>
  .lc-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:0 16px; }
  .lc-item { border:1.5px solid #e0e7ef; border-radius:12px; padding:12px 16px; margin-bottom:10px; background:#fff; }
  .lc-item > summary { cursor:pointer; font-weight:800; font-size:14px; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
  .lc-pill { font-size:11px; font-weight:800; padding:2px 9px; border-radius:10px; background:#e3f2fd; color:#1565c0; }
  .lc-pill.h { background:#fdecea; color:#c62828; }
  .lc-pill.off { background:#eee; color:#777; }
  .lc-staff { display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; margin-bottom:10px; padding-bottom:10px; border-bottom:1px solid #f0f4f8; }
  .lc-staff .form-group { margin:0; flex:1 1 160px; }

  .lc-section { max-width:900px; margin-bottom:24px; scroll-margin-top:16px; }
  .lc-where { font-size:13px; color:#1565c0; font-weight:700; background:#eef5ff; border-radius:8px; padding:8px 12px; margin-bottom:16px; }
  .lc-where i { margin-right:4px; }
  .lc-block { border:1.5px solid #e0e7ef; border-radius:12px; margin-bottom:14px; background:#fff; }
  .lc-block-head, .lc-block > summary { display:flex; align-items:center; gap:10px; flex-wrap:wrap; padding:12px 16px; font-size:14px; font-weight:800; }
  .lc-block > summary { cursor:pointer; }
  .lc-block-head { border-bottom:1px solid #f0f4f8; }
  .lc-block-body { padding:14px 16px 16px; }
  .lc-block > summary + .lc-block-body { border-top:1px solid #f0f4f8; }
  .lc-tag { font-size:11px; font-weight:800; padding:2px 9px; border-radius:10px; }
  .lc-tag.now { background:#e8f5e9; color:#2e7d32; }
  .lc-tag.sometimes { background:#fff4e0; color:#b26a00; }
  .lc-tag.rare { background:#eee; color:#666; }
  .lc-hint { font-size:12.5px; color:#777; font-weight:600; margin-bottom:10px; }
  .lc-rare { margin-top:6px; }
  .lc-rare > summary, .lc-mini { cursor:pointer; font-size:13px; font-weight:800; color:#555; }
  .lc-jump { display:flex; gap:8px; flex-wrap:wrap; max-width:900px; margin-bottom:20px; }
  .lc-jump a { text-decoration:none; font-size:13px; font-weight:800; color:#1a73e8; background:#fff; border:1.5px solid #cfe0fb; border-radius:100px; padding:7px 16px; }
  .lc-jump a:hover { background:#e8f0fe; }
  .lc-routine { max-width:900px; background:#fff; border:1.5px solid #e0e7ef; border-radius:12px; padding:14px 18px; margin-bottom:16px; font-size:13.5px; color:#555; font-weight:600; line-height:1.7; }
  .lc-routine b { color:#222; }
  .lc-top { font-size:12.5px; font-weight:700; color:#1a73e8; text-decoration:none; }
</style>

<span id="lc-top"></span>
<?php if ($success): ?><div class="alert alert-success"><?= h($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

<p style="max-width:900px;margin-bottom:12px;font-size:14px;color:#555;font-weight:600;">
  Everything here appears on the public landing page. Changes show up right after you save.
  The sections below follow the same order as the landing page menu.
  <a href="../landing.php" target="_blank" rel="noopener" style="color:#1a73e8;">Open landing page ↗</a>
</p>

<div class="lc-routine">
  <b>Routine check (every few months):</b>
  1) Verify the office numbers against malita.gov.ph or call a few of them.
  2) Update the "Office numbers as of" date in <a href="#hotlines" style="color:#1a73e8;">Hotlines</a>.
  3) Add new stories and delete outdated ones in <a href="#news" style="color:#1a73e8;">News</a>.
</div>

<nav class="lc-jump" aria-label="Jump to section">
  <a href="#about">About</a>
  <a href="#features">Features</a>
  <a href="#services">Services</a>
  <a href="#news">News</a>
  <a href="#hotlines">Hotlines</a>
</nav>

<!-- ============ ABOUT ============ -->
<?php lc_section_open('about', 'About', 'About Malita, Message from the Mayor, and the MENRO spotlight (head, hours, staff, vision and mission).'); ?>

  <?php if (!$byKey): ?>
    <p style="color:#c62828;font-weight:700;">No settings found. Run migrations/add_landing_content.sql on this database first.</p>
  <?php endif; ?>

  <?php
  lc_block('Mayor', 'now', function () use ($byKey) {
      settings_form(['mayor_name', 'mayor_title', 'mayor_photo', 'mayor_message'], [], $byKey, 'about', 'Save Mayor');
  }, false, 'Update after an election, or when the mayor changes the message. Photo links must start with http:// or https://');

  lc_block('MENRO head & staff', 'now', function () use ($byKey, $staff) {
      settings_form(['menro_head_name', 'menro_head_title', 'menro_head_photo'], [], $byKey, 'about', 'Save MENRO head');
      echo '<h4 style="font-size:13px;font-weight:800;color:#2e7d32;margin:18px 0 10px;">Department staff</h4>';
      echo '<p class="lc-hint">Update when people are hired, transferred or leave, and when job order staff change.</p>';
      foreach (array_merge($staff, [['id' => 0, 'name' => '', 'role' => '', 'photo_url' => '', 'sort_order' => 100]]) as $m):
          $mid = (int)$m['id']; ?>
          <form method="POST" class="lc-staff" <?= $mid === 0 ? 'style="border-bottom:none;margin-top:14px;"' : '' ?>>
            <input type="hidden" name="action" value="staff_save"><input type="hidden" name="back" value="about"><input type="hidden" name="id" value="<?= $mid ?>">
            <div class="form-group"><label><?= $mid ? 'Name' : 'New staff: name' ?></label><input class="form-control" name="name" maxlength="100" required value="<?= h($m['name']) ?>"></div>
            <div class="form-group"><label>Role</label><input class="form-control" name="role" maxlength="80" value="<?= h($m['role']) ?>"></div>
            <div class="form-group"><label>Photo link</label><input class="form-control" name="photo_url" maxlength="500" value="<?= h($m['photo_url']) ?>"></div>
            <div class="form-group" style="flex:0 0 80px;"><label>Order</label><input type="number" class="form-control" name="sort_order" value="<?= (int)$m['sort_order'] ?>"></div>
            <button type="submit" class="btn btn-primary btn-sm"><?= $mid ? 'Save' : 'Add' ?></button>
            <?php if ($mid): ?>
              <button type="submit" form="del-staff-<?= $mid ?>" class="btn btn-danger btn-sm" onclick="return confirm('Remove this staff member?');">Remove</button>
            <?php endif; ?>
          </form>
          <?php if ($mid): ?>
            <form method="POST" id="del-staff-<?= $mid ?>" style="display:none;"><input type="hidden" name="action" value="staff_delete"><input type="hidden" name="back" value="about"><input type="hidden" name="id" value="<?= $mid ?>"></form>
          <?php endif;
      endforeach;
  });

  lc_block('MENRO office hours', 'sometimes', function () use ($byKey) {
      settings_form(['menro_hours'], [], $byKey, 'about', 'Save hours');
  }, false, 'Change this if the schedule changes, for example for holidays.');

  lc_block('MENRO vision & mission', 'rare', function () use ($byKey) {
      settings_form(['menro_vision', 'menro_mission'], [], $byKey, 'about', 'Save vision & mission');
  }, true, 'These are official statements and rarely change.');

  if ($otherKeys) {
      lc_block('Other details', 'rare', function () use ($byKey, $otherKeys) {
          settings_form($otherKeys, [], $byKey, 'about', 'Save other details');
      }, true);
  }
  ?>
  <p class="lc-hint">The MENRO and Agriculture phone numbers and emails shown in the About text come from the Offices in <a href="#services" style="color:#1a73e8;">Services</a> and <a href="#hotlines" style="color:#1a73e8;">Hotlines</a>.</p>

<?php lc_section_close(); ?>

<!-- ============ FEATURES ============ -->
<?php lc_section_open('features', 'Features', 'The six "Everything Your Barangay Needs" cards (Complaint Reporting, LGU Announcements, Garbage Collection Tracking, Live Driver Location, Admin Dashboard, Instant Notifications).'); ?>
  <p style="font-size:14px;color:#555;font-weight:600;line-height:1.7;">
    Nothing to edit here. These cards describe what the BiMAP app does, so they only change when the app gets a new feature.
    If that happens, edit the Features section directly in <code>landing.php</code>.
  </p>
<?php lc_section_close(); ?>

<!-- ============ SERVICES ============ -->
<?php lc_section_open('services', 'Services', 'The "LGU Malita Service Offices" cards.'); ?>

  <?php
  lc_block('Service offices', 'now', function () use ($svcOffices) {
      echo '<p class="lc-hint">Phone numbers and emails change most often, so check them first. One office can appear in Services, Hotlines, or both.</p>';
      foreach ($svcOffices as $o) office_item($o, 'services');
      echo '<details class="lc-item" style="border-style:dashed;"><summary style="color:#1a73e8;">+ Add office</summary>';
      office_form([], 'services');
      echo '</details>';
  });

  if ($hiddenOffices) {
      lc_block('Hidden offices (not shown anywhere)', 'rare', function () use ($hiddenOffices) {
          echo '<p class="lc-hint">Tick "Show in Services" or "Show in Hotlines" to bring an office back.</p>';
          foreach ($hiddenOffices as $o) office_item($o, 'services');
      }, true);
  }
  ?>

<?php lc_section_close(); ?>

<!-- ============ NEWS ============ -->
<?php lc_section_open('news', 'News', 'The "Latest from LGU Malita" section: one big featured story and a side list.'); ?>

  <?php
  lc_block('Landing page news', 'now', function () use ($news) {
      echo '<p class="lc-hint">This goes stale fastest: add new stories and delete old ones. It is separate from in-app Announcements, which go to residents and drivers. Mark one story as Featured for the big card; the rest appear in the side list.</p>';
      foreach ($news as $n): ?>
        <details class="lc-item">
          <summary>
            <?= h($n['title']) ?>
            <?php if ($n['is_featured']): ?><span class="lc-pill">Featured</span><?php endif; ?>
            <span style="font-weight:600;color:#777;"><?= h($n['news_date']) ?></span>
          </summary>
          <?php news_form($n); ?>
        </details>
      <?php endforeach; ?>
      <details class="lc-item" style="border-style:dashed;">
        <summary style="color:#1a73e8;">+ Add news</summary>
        <?php news_form([]); ?>
      </details>
      <?php
  });
  ?>

<?php lc_section_close(); ?>

<!-- ============ HOTLINES ============ -->
<?php lc_section_open('hotlines', 'Hotlines', 'The "Emergency & Office Hotlines" cards, the "Office numbers as of" line, and the Municipal Hall contact box.'); ?>

  <?php
  lc_block('"Office numbers as of" date', 'now', function () use ($byKey) {
      settings_form(['contacts_as_of'], [], $byKey, 'hotlines', 'Save date');
  }, false, 'Update this every time you verify the numbers, so visitors know the list is current.');

  lc_block('Hotline offices', 'now', function () use ($hotOffices) {
      echo '<p class="lc-hint">A wrong emergency number is the biggest risk on the page, so keep these accurate (BFP, police, MDRRMO, MSWDO, MENRO and others).</p>';
      foreach ($hotOffices as $o) office_item($o, 'hotlines');
      echo '<details class="lc-item" style="border-style:dashed;"><summary style="color:#1a73e8;">+ Add hotline</summary>';
      office_form([], 'hotlines');
      echo '</details>';
  });

  lc_block('Municipal Hall & contacts', 'sometimes', function () use ($byKey) {
      settings_form(['vice_mayor_phone', 'admin_office_phone', 'hall_email'], ['hall_address'], $byKey, 'hotlines', 'Save contacts');
  }, false, 'Vice Mayor and Admin Office phones change occasionally. The hall address is also shown in the blue banner near the top of the landing page.');
  ?>

<?php lc_section_close(); ?>

<?php include '../includes/admin_footer.php'; ?>
