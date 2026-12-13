<?php
session_start();
require_once '../includes/db.php';
requireAdminLogin(); // before ANY handling below
require_once '../includes/landing_helpers.php';

$page_title = 'Landing Page Content';
$active_nav = 'landing';

$success = '';
$error   = '';
$colors  = ['red', 'blue', 'orange', 'green', 'purple', 'teal'];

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

// ---------- handlers ----------
$action = $_POST['action'] ?? '';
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
                if (!$error) $success = 'Landing page details saved.';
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
    } catch (Throwable $e) {
        error_log('landing_content: ' . $e->getMessage());
        $error = 'Could not save. Did you run migrations/add_landing_content.sql on this database? If you did, a duplicate name or title may be the cause.';
    }
}

// ---------- data for the page (after handlers, so it shows the latest) ----------
$settingRows = landing_rows("SELECT * FROM site_setting ORDER BY FIELD(group_name,'officials','menro','hall'), sort_order, setting_key");
$groups = [];
foreach ($settingRows as $r) $groups[$r['group_name']][] = $r;
$groupTitles = ['officials' => 'Mayor', 'menro' => 'MENRO', 'hall' => 'Municipal Hall & Contacts'];

$offices = landing_rows("SELECT * FROM landing_office ORDER BY sort_order, id");
$staff   = landing_rows("SELECT * FROM landing_staff ORDER BY sort_order, id");
$news    = landing_rows("SELECT * FROM landing_news ORDER BY sort_order, id");

// ---------- form renderers ----------
function office_form(array $o): void {
    global $colors;
    $id = (int)($o['id'] ?? 0);
    $v  = fn($k, $d = '') => h($o[$k] ?? $d);
    ?>
    <form method="POST" style="margin-top:12px;">
      <input type="hidden" name="action" value="office_save">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="lc-grid">
        <div class="form-group"><label>Service title</label><input class="form-control" name="service_title" maxlength="120" value="<?= $v('service_title') ?>"></div>
        <div class="form-group"><label>Hotline name</label><input class="form-control" name="hotline_name" maxlength="100" value="<?= $v('hotline_name') ?>"></div>
        <div class="form-group"><label>Hotline label (e.g. Emergency)</label><input class="form-control" name="hotline_label" maxlength="40" value="<?= $v('hotline_label') ?>"></div>
        <div class="form-group"><label>Phone</label><input class="form-control" name="phone" maxlength="40" value="<?= $v('phone') ?>"></div>
        <div class="form-group"><label>2nd phone (optional)</label><input class="form-control" name="phone2" maxlength="40" value="<?= $v('phone2') ?>"></div>
        <div class="form-group"><label>Email (optional)</label><input class="form-control" name="email" maxlength="120" value="<?= $v('email') ?>"></div>
      </div>
      <div class="form-group"><label>Service description</label><textarea class="form-control" name="service_desc" maxlength="400" style="min-height:70px;"><?= $v('service_desc') ?></textarea></div>
      <details style="margin-bottom:12px;">
        <summary style="cursor:pointer;font-size:13px;font-weight:800;color:#555;">Icons &amp; colors (optional)</summary>
        <div class="lc-grid" style="margin-top:10px;">
          <div class="form-group"><label>Service icon (Font Awesome, e.g. fa-leaf)</label><input class="form-control" name="service_icon" value="<?= $v('service_icon', 'fa-building') ?>"></div>
          <div class="form-group"><label>Hotline icon</label><input class="form-control" name="hotline_icon" value="<?= $v('hotline_icon', 'fa-phone') ?>"></div>
          <div class="form-group"><label>Hotline color</label>
            <select class="form-control" name="hotline_color">
              <?php foreach ($colors as $c): ?><option value="<?= $c ?>" <?= ($o['hotline_color'] ?? 'blue') === $c ? 'selected' : '' ?>><?= ucfirst($c) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
      </details>
      <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap;">
        <label class="radio-label"><input type="checkbox" name="show_in_services" <?= ($id === 0 || !empty($o['show_in_services'])) ? 'checked' : '' ?>> Show in Services</label>
        <label class="radio-label"><input type="checkbox" name="show_in_hotlines" <?= !empty($o['show_in_hotlines']) ? 'checked' : '' ?>> Show in Hotlines</label>
        <label class="radio-label">Order <input type="number" name="sort_order" class="form-control" style="width:80px;" value="<?= (int)($o['sort_order'] ?? 100) ?>"></label>
        <button type="submit" class="btn btn-primary"><?= $id ? 'Save changes' : 'Add office' ?></button>
      </div>
    </form>
    <?php if ($id): ?>
    <form method="POST" style="margin-top:8px;" onsubmit="return confirm('Delete this office?');">
      <input type="hidden" name="action" value="office_delete"><input type="hidden" name="id" value="<?= $id ?>">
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
      <input type="hidden" name="action" value="news_delete"><input type="hidden" name="id" value="<?= $id ?>">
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
</style>

<?php if ($success): ?><div class="alert alert-success"><?= h($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

<p style="max-width:900px;margin-bottom:16px;font-size:14px;color:#555;font-weight:600;">
  Everything here appears on the public landing page. Changes show up right after you save.
  <a href="../landing.php" target="_blank" rel="noopener" style="color:#1a73e8;">Open landing page ↗</a>
</p>

<!-- GENERAL DETAILS -->
<div class="card" style="max-width:900px;margin-bottom:20px;">
  <div class="card-header"><h2>Officials, MENRO &amp; Municipal Hall</h2></div>
  <div class="card-body" style="padding:20px;">
    <form method="POST">
      <input type="hidden" name="action" value="save_settings">
      <?php foreach ($groups as $g => $rows): ?>
        <h3 style="font-size:14px;color:#1a73e8;margin:6px 0 12px;"><?= h($groupTitles[$g] ?? ucfirst($g)) ?></h3>
        <div class="lc-grid">
        <?php foreach ($rows as $r): ?>
          <div class="form-group" <?= $r['input_type'] === 'textarea' ? 'style="grid-column:1/-1;"' : '' ?>>
            <label><?= h($r['label']) ?></label>
            <?php if ($r['input_type'] === 'textarea'): ?>
              <textarea class="form-control" name="s[<?= h($r['setting_key']) ?>]"><?= h($r['setting_value']) ?></textarea>
            <?php else: ?>
              <input class="form-control" name="s[<?= h($r['setting_key']) ?>]" value="<?= h($r['setting_value']) ?>">
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$groups): ?><p style="color:#c62828;font-weight:700;">No settings found. Run migrations/add_landing_content.sql on this database first.</p><?php endif; ?>
      <button type="submit" class="btn btn-primary" style="margin-top:8px;">Save details</button>
    </form>
  </div>
</div>

<!-- OFFICES -->
<div class="card" style="max-width:900px;margin-bottom:20px;">
  <div class="card-header"><h2>Offices: Services &amp; Hotlines</h2></div>
  <div class="card-body" style="padding:20px;">
    <p style="font-size:13px;color:#777;font-weight:600;margin-bottom:14px;">One office can appear in the Services section, the Hotlines section, or both. Change a phone number once and it updates everywhere.</p>
    <?php foreach ($offices as $o): ?>
      <details class="lc-item">
        <summary>
          <?= h($o['service_title'] !== '' ? $o['service_title'] : $o['hotline_name']) ?>
          <span style="font-weight:600;color:#777;"><?= h($o['phone']) ?></span>
          <?php if ($o['show_in_services']): ?><span class="lc-pill">Services</span><?php endif; ?>
          <?php if ($o['show_in_hotlines']): ?><span class="lc-pill h">Hotlines</span><?php endif; ?>
          <?php if (!$o['show_in_services'] && !$o['show_in_hotlines']): ?><span class="lc-pill off">Hidden</span><?php endif; ?>
        </summary>
        <?php office_form($o); ?>
      </details>
    <?php endforeach; ?>
    <details class="lc-item" style="border-style:dashed;">
      <summary style="color:#1a73e8;">+ Add office</summary>
      <?php office_form([]); ?>
    </details>
  </div>
</div>

<!-- STAFF -->
<div class="card" style="max-width:900px;margin-bottom:20px;">
  <div class="card-header"><h2>MENRO Department Staff</h2></div>
  <div class="card-body" style="padding:20px;">
    <?php foreach (array_merge($staff, [['id' => 0, 'name' => '', 'role' => '', 'photo_url' => '', 'sort_order' => 100]]) as $m): $mid = (int)$m['id']; ?>
      <form method="POST" class="lc-staff" <?= $mid === 0 ? 'style="border-bottom:none;margin-top:14px;"' : '' ?>>
        <input type="hidden" name="action" value="staff_save"><input type="hidden" name="id" value="<?= $mid ?>">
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
        <form method="POST" id="del-staff-<?= $mid ?>" style="display:none;"><input type="hidden" name="action" value="staff_delete"><input type="hidden" name="id" value="<?= $mid ?>"></form>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</div>

<!-- NEWS -->
<div class="card" style="max-width:900px;margin-bottom:20px;">
  <div class="card-header"><h2>Landing Page News</h2></div>
  <div class="card-body" style="padding:20px;">
    <p style="font-size:13px;color:#777;font-weight:600;margin-bottom:14px;">This is separate from in-app Announcements, which go to residents and drivers. Mark one story as Featured for the big card; the rest appear in the side list.</p>
    <?php foreach ($news as $n): ?>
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
  </div>
</div>

<?php include '../includes/admin_footer.php'; ?>
