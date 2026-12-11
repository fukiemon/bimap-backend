<?php
session_start();
require_once '../includes/db.php';
requireAdminLogin(); // before ANY handling below

$page_title = 'Collection Schedule';
$active_nav = 'schedule';

$TYPES = [
    'residual'          => 'Residual',
    'biodegradable'     => 'Biodegradable (Malata)',
    'non_biodegradable' => 'Non-Biodegradable (Dili Malata)',
    'recyclable'        => 'Recyclable (Magamit pa)',
    'special'           => 'Special (Makahilo)',
];
$TYPE_COLORS = [
    'residual'          => ['#efebe9', '#5d4037'],
    'biodegradable'     => ['#e8f5e9', '#2e7d32'],
    'non_biodegradable' => ['#eceff1', '#455a64'],
    'recyclable'        => ['#e3f2fd', '#1565c0'],
    'special'           => ['#fff3e0', '#e65100'],
];
$DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

// ---------------------------------------------------------------- helpers
// Barangay names. Used ONLY to warn when someone types a barangay as a route stop.
const BARANGAY_NAMES = [
    'Bito','Bolila','Buhangin','Culaman','Datu Danwata','Demoloc','Felis','Fishing Village',
    'Kibalatong','Kidalapong','Kilalag','Kinangan','Lacaron','Lagumit','Lais','Little Baguio',
    'Macol','Mana','Manuel Peralta','New Argao','Pangaleon','Pangian','Pinalpalan','Poblacion',
    'Sangay','Talogoy','Tical','Ticulon','Tingolo','Tubalan',
];
function barangay_like_stops($placesText) {
    $names = array_map('mb_strtolower', BARANGAY_NAMES);
    $out = [];
    foreach (preg_split('/\R/', (string)$placesText) as $p) {
        $p = trim($p);
        if ($p !== '' && in_array(mb_strtolower($p), $names, true)) $out[] = $p;
    }
    return $out;
}

function log_activity($conn, $text) {
    $s = $conn->prepare("INSERT INTO activity_log (action) VALUES (?)");
    $s->bind_param('s', $text);
    $s->execute();
}

// Stamps the driver so their app shows the "schedule updated" badge.
function notify_driver($conn, $driverId) {
    if (!$driverId) return;
    $s = $conn->prepare("UPDATE driver SET schedule_updated_at = NOW() WHERE id = ?");
    $s->bind_param('i', $driverId);
    $s->execute();
}

// Name of the logged-in admin, saved on the assignment so the driver app can
// show "Assigned by ...". If your admin login stores the name under another
// session key, add that key to this list.
function current_admin_name() {
    foreach (['admin_name', 'admin_username', 'username', 'full_name', 'name'] as $k) {
        if (!empty($_SESSION[$k])) return mb_substr((string)$_SESSION[$k], 0, 100);
    }
    return 'Admin';
}

function read_form($conn, $TYPES, $DAYS) {
    $driverId = (int)($_POST['driver_id'] ?? 0);
    if ($driverId) {
        $s = $conn->prepare("SELECT id FROM driver WHERE id = ? AND is_verified = 1 LIMIT 1");
        $s->bind_param('i', $driverId);
        $s->execute();
        if (!$s->get_result()->fetch_assoc()) return [null, 'Selected driver was not found.'];
    } else {
        $driverId = null;
    }

    $type = $_POST['collection_type'] ?? '';
    if (!isset($TYPES[$type])) return [null, 'Choose a collection type.'];

    $clusterId = (int)($_POST['cluster_id'] ?? 0);
    if ($clusterId) {
        $s = $conn->prepare("SELECT id FROM cluster WHERE id = ? LIMIT 1");
        $s->bind_param('i', $clusterId);
        $s->execute();
        if (!$s->get_result()->fetch_assoc()) return [null, 'Selected cluster was not found.'];
    } else {
        $clusterId = null;
    }

    $weeks = array_filter(array_map('intval', (array)($_POST['weeks'] ?? [])), fn($w) => $w >= 1 && $w <= 4);
    $weeks = array_values(array_unique($weeks));
    sort($weeks);
    if (!$weeks) return [null, 'Pick at least one week.'];

    $posted = (array)($_POST['days'] ?? []);
    $days = array_values(array_filter($DAYS, fn($d) => in_array($d, $posted, true)));
    if (!$days) return [null, 'Pick at least one day (Monday to Friday).'];

    // "places" column = the route stops the driver ticks off and submits.
    $lines = preg_split('/\R/', (string)($_POST['places'] ?? ''));
    $lines = array_values(array_filter(array_map('trim', $lines), 'strlen'));
    if (!$lines) return [null, 'Enter at least one route stop (one per line).'];

    return [[
        'driver_id' => $driverId,
        'type'      => $type,
        'cluster_id'=> $clusterId,
        'weeks'     => implode(',', $weeks),
        'days'      => implode(',', $days),
        'time'      => mb_substr(trim($_POST['time_range'] ?? ''), 0, 50),
        'places'    => implode("\n", $lines),
        'notes'     => trim($_POST['notes'] ?? ''),
    ], null];
}

// Same driver, same week AND same day as another assignment -> warn (not block).
function find_overlaps($conn, $driverId, $weeksCsv, $daysCsv, $excludeId) {
    if (!$driverId) return [];
    $s = $conn->prepare(
        "SELECT a.id, a.collection_type, a.weeks, a.days, c.name AS cluster_name
         FROM schedule_assignment a LEFT JOIN cluster c ON c.id = a.cluster_id
         WHERE a.driver_id = ? AND a.id <> ?"
    );
    $s->bind_param('ii', $driverId, $excludeId);
    $s->execute();
    $mine = [explode(',', $weeksCsv), explode(',', $daysCsv)];
    $out = [];
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        if (array_intersect(explode(',', $r['weeks']), $mine[0]) && array_intersect(explode(',', $r['days']), $mine[1])) {
            $out[] = ($r['cluster_name'] ?: 'No cluster') . ' (' . $r['collection_type'] . ')';
        }
    }
    return $out;
}

function summary($TYPES, $d, $clusterName) {
    return $TYPES[$d['type']] . ($clusterName ? " - $clusterName" : '') . " ({$d['days']}; week {$d['weeks']})";
}

function cluster_name($conn, $id) {
    if (!$id) return null;
    $s = $conn->prepare("SELECT name FROM cluster WHERE id = ?");
    $s->bind_param('i', $id);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    return $r['name'] ?? null;
}

// ---------------------------------------------------------------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        [$d, $err] = read_form($conn, $TYPES, $DAYS);
        if ($err) {
            $_SESSION['flash_err'] = $err;
            header('Location: schedule.php'); exit;
        }
        $cName = cluster_name($conn, $d['cluster_id']);
        $by = current_admin_name();

        if ($action === 'create') {
            $s = $conn->prepare(
                "INSERT INTO schedule_assignment (driver_id, collection_type, cluster_id, weeks, days, time_range, places, notes, assigned_by)
                 VALUES (?,?,?,?,?,?,?,?,?)"
            );
            $s->bind_param('isissssss', $d['driver_id'], $d['type'], $d['cluster_id'], $d['weeks'], $d['days'], $d['time'], $d['places'], $d['notes'], $by);
            $s->execute();
            $newId = $conn->insert_id;
            notify_driver($conn, $d['driver_id']);
            log_activity($conn, 'Schedule assignment added: ' . summary($TYPES, $d, $cName));
            $_SESSION['flash'] = 'Assignment added.' . ($d['driver_id'] ? ' The driver will be notified.' : '');
            $overlaps = find_overlaps($conn, $d['driver_id'], $d['weeks'], $d['days'], $newId);
        } else {
            $id = (int)($_POST['assignment_id'] ?? 0);
            $o = $conn->prepare("SELECT driver_id FROM schedule_assignment WHERE id = ?");
            $o->bind_param('i', $id);
            $o->execute();
            $old = $o->get_result()->fetch_assoc();
            if (!$old) {
                $_SESSION['flash_err'] = 'Assignment not found.';
                header('Location: schedule.php'); exit;
            }
            $s = $conn->prepare(
                "UPDATE schedule_assignment SET driver_id=?, collection_type=?, cluster_id=?, weeks=?, days=?, time_range=?, places=?, notes=?, assigned_by=?
                 WHERE id=?"
            );
            $s->bind_param('isissssssi', $d['driver_id'], $d['type'], $d['cluster_id'], $d['weeks'], $d['days'], $d['time'], $d['places'], $d['notes'], $by, $id);
            $s->execute();
            // Notify the new driver AND the previous one (if it moved).
            notify_driver($conn, $d['driver_id']);
            if ($old['driver_id'] && (int)$old['driver_id'] !== (int)$d['driver_id']) notify_driver($conn, (int)$old['driver_id']);
            log_activity($conn, 'Schedule assignment updated: ' . summary($TYPES, $d, $cName));
            $_SESSION['flash'] = 'Assignment updated.' . ($d['driver_id'] ? ' The driver will be notified.' : '');
            $overlaps = find_overlaps($conn, $d['driver_id'], $d['weeks'], $d['days'], $id);
        }
        $warn = [];
        if (!empty($overlaps)) {
            $warn[] = 'Heads up: this driver already has an assignment on the same day and week: ' . implode(', ', $overlaps) . '.';
        }
        $brgyStops = barangay_like_stops($d['places']);
        if ($brgyStops) {
            $warn[] = 'These route stops are barangay names: ' . implode(', ', $brgyStops) . '. Route stops should be the specific places the driver collects at.';
        }
        if ($warn) $_SESSION['flash_warn'] = implode(' ', $warn);

    } elseif ($action === 'delete') {
        $id = (int)($_POST['assignment_id'] ?? 0);
        $o = $conn->prepare("SELECT driver_id FROM schedule_assignment WHERE id = ?");
        $o->bind_param('i', $id);
        $o->execute();
        $old = $o->get_result()->fetch_assoc();
        if ($old) {
            $s = $conn->prepare("DELETE FROM schedule_assignment WHERE id = ?");
            $s->bind_param('i', $id);
            $s->execute();
            notify_driver($conn, (int)$old['driver_id']);
            log_activity($conn, "Schedule assignment #$id deleted");
            $_SESSION['flash'] = 'Assignment deleted.';
        }

    } elseif ($action === 'bulk_delete') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0)));
        if (!$ids) {
            $_SESSION['flash_err'] = 'Tick at least one assignment to delete.';
        } else {
            $in = implode(',', $ids); // integers only
            try {
                $found = $conn->query("SELECT id, driver_id FROM schedule_assignment WHERE id IN ($in)")->fetch_all(MYSQLI_ASSOC);
                if ($found) {
                    $conn->begin_transaction();
                    $conn->query("DELETE FROM schedule_assignment WHERE id IN ($in)");
                    $conn->commit();
                    $driverIds = array_unique(array_filter(array_map(fn($f) => (int)$f['driver_id'], $found)));
                    foreach ($driverIds as $did) notify_driver($conn, $did);
                    log_activity($conn, count($found) . ' schedule assignments deleted (#' . implode(', #', array_column($found, 'id')) . ')');
                    $_SESSION['flash'] = count($found) . ' assignment' . (count($found) === 1 ? '' : 's') . ' deleted.';
                } else {
                    $_SESSION['flash_err'] = 'Those assignments were already deleted.';
                }
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('bulk delete failed: ' . $e->getMessage());
                $_SESSION['flash_err'] = 'Could not delete the selected assignments.';
            }
        }
    }
    header('Location: schedule.php' . (isset($_POST['keep_filter']) && $_POST['keep_filter'] !== '' ? '?driver=' . urlencode($_POST['keep_filter']) : ''));
    exit;
}

$flash     = $_SESSION['flash'] ?? null;
$flashWarn = $_SESSION['flash_warn'] ?? null;
$flashErr  = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash'], $_SESSION['flash_warn'], $_SESSION['flash_err']);

// ---------------------------------------------------------------- data
$drivers  = $conn->query("SELECT id, first_name, last_name, is_suspended FROM driver WHERE is_verified = 1 ORDER BY first_name, last_name")->fetch_all(MYSQLI_ASSOC);
$clusters = $conn->query("SELECT id, name FROM cluster ORDER BY id")->fetch_all(MYSQLI_ASSOC);

$filter = $_GET['driver'] ?? '';
$where = '';
if ($filter === 'none') $where = 'WHERE a.driver_id IS NULL';
elseif (ctype_digit($filter) && (int)$filter > 0) $where = 'WHERE a.driver_id = ' . (int)$filter;

$rows = $conn->query(
    "SELECT a.*, c.name AS cluster_name, d.first_name, d.last_name
     FROM schedule_assignment a
     LEFT JOIN cluster c ON c.id = a.cluster_id
     LEFT JOIN driver d ON d.id = a.driver_id
     $where
     ORDER BY (a.driver_id IS NULL), d.first_name, a.cluster_id, a.id"
)->fetch_all(MYSQLI_ASSOC);

function day_abbr($csv) {
    return implode(', ', array_map(fn($d) => substr($d, 0, 3), explode(',', $csv)));
}
function weeks_label($csv) {
    return $csv === '1,2,3,4' ? 'Every week' : 'Week ' . str_replace(',', ', ', $csv);
}

include '../includes/admin_header.php';
?>

<style>
.type-badge{display:inline-block;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:800;white-space:nowrap}
.unassigned{display:inline-block;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:800;background:#fff3cd;color:#856404}
.places-preview{font-size:12px;color:#666;max-width:260px}
.checks{display:flex;flex-wrap:wrap;gap:10px 16px}
.checks label{display:flex;align-items:center;gap:6px;font-weight:700;font-size:13px;margin:0;cursor:pointer}
.checks input{width:16px;height:16px;accent-color:#1a73e8}
.hint{font-size:11px;color:#9baabb;font-weight:600;margin-top:4px}
.alert-warn{background:#fff8e1;color:#7a5b00;border:1px solid #ffe082}
.toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}
.toolbar form{display:flex;gap:10px;align-items:center;margin:0}
.toolbar .tb-group{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.toolbar .btn{height:44px;padding:0 20px;display:inline-flex;align-items:center;justify-content:center;white-space:nowrap;box-sizing:border-box;text-decoration:none}
.toolbar select.form-control{height:44px;margin:0;min-width:220px;max-width:260px}
.sched-table{width:100%;border-collapse:collapse}
.row-check,#chkAll{width:16px;height:16px;accent-color:#1a73e8;cursor:pointer}
.bulk-bar{display:none;align-items:center;gap:14px;background:#fff3f3;border:1px solid #f5c2c2;color:#a02020;padding:10px 16px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:700}
.bulk-bar .btn{height:36px;padding:0 16px}
.stop-warn{font-size:11px;color:#d93025;font-weight:700;margin-top:4px;max-width:260px;line-height:1.4}
.sched-table thead tr{border-bottom:2px solid #e0e8f4}
.th{padding:14px 16px;font-size:12px;font-weight:800;color:#6b7a99;text-align:left;white-space:nowrap;vertical-align:middle}
.td{padding:14px 16px;vertical-align:middle}
</style>

<?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($flashWarn): ?><div class="alert alert-warn"><?= htmlspecialchars($flashWarn) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-error"><?= htmlspecialchars($flashErr) ?></div><?php endif; ?>

<div class="toolbar">
  <form method="GET">
    <select name="driver" class="form-control">
      <option value="">All drivers</option>
      <option value="none" <?= $filter === 'none' ? 'selected' : '' ?>>Unassigned</option>
      <?php foreach ($drivers as $d): ?>
        <option value="<?= (int)$d['id'] ?>" <?= $filter === (string)$d['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-primary">Filter</button>
  </form>
  <div class="tb-group">
    <a href="driver_barangays.php" class="btn btn-primary">Driver Barangays</a>
    <a href="collection_reports.php" class="btn btn-primary">Collection Reports</a>
    <button class="btn btn-primary" onclick="openModal(null)">+ Add Assignment</button>
  </div>
</div>

<form method="POST" id="bulkForm" onsubmit="return confirmBulk()">
  <input type="hidden" name="action" value="bulk_delete">
  <input type="hidden" name="keep_filter" value="<?= htmlspecialchars($filter) ?>">
</form>
<div id="bulkBar" class="bulk-bar">
  <span><strong id="bulkCount">0</strong> selected</span>
  <button type="submit" form="bulkForm" class="btn btn-danger">Delete selected</button>
</div>

<div class="card" style="overflow-x:auto;">
  <table class="sched-table">
    <thead>
      <tr>
        <th class="th" style="width:40px;"><input type="checkbox" id="chkAll" title="Select all"></th>
        <th class="th">Driver</th>
        <th class="th">Collection</th>
        <th class="th">Cluster</th>
        <th class="th">Weeks</th>
        <th class="th">Days</th>
        <th class="th">Route stops</th>
        <th class="th">Assigned by</th>
        <th class="th">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" style="text-align:center;padding:40px;color:#aaa;">No assignments yet.</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r):
          $colors = $TYPE_COLORS[$r['collection_type']] ?? ['#eee', '#333'];
          $places = array_values(array_filter(array_map('trim', preg_split('/\R/', $r['places']))));
          $badStops = barangay_like_stops($r['places']);
          $payload = [
              'id' => (int)$r['id'],
              'driver_id' => $r['driver_id'] ? (int)$r['driver_id'] : null,
              'collection_type' => $r['collection_type'],
              'cluster_id' => $r['cluster_id'] ? (int)$r['cluster_id'] : null,
              'weeks' => array_map('intval', explode(',', $r['weeks'])),
              'days' => explode(',', $r['days']),
              'time_range' => $r['time_range'] ?? '',
              'places' => implode("\n", $places),
              'notes' => $r['notes'] ?? '',
          ];
      ?>
      <tr style="border-bottom:1px solid #f0f4f8;">
        <td class="td"><input type="checkbox" class="row-check" name="ids[]" value="<?= (int)$r['id'] ?>" form="bulkForm"></td>
        <td class="td" style="font-weight:700;">
          <?php if ($r['driver_id']): ?>
            <?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?>
          <?php else: ?>
            <span class="unassigned">Unassigned</span>
          <?php endif; ?>
        </td>
        <td class="td"><span class="type-badge" style="background:<?= $colors[0] ?>;color:<?= $colors[1] ?>;"><?= htmlspecialchars($TYPES[$r['collection_type']] ?? $r['collection_type']) ?></span></td>
        <td class="td"><?= htmlspecialchars($r['cluster_name'] ?? '—') ?></td>
        <td class="td"><?= htmlspecialchars(weeks_label($r['weeks'])) ?></td>
        <td class="td"><?= htmlspecialchars(day_abbr($r['days'])) ?></td>
        <td class="td">
          <div class="places-preview" title="<?= htmlspecialchars(implode(', ', $places)) ?>">
            <strong><?= count($places) ?> stop<?= count($places) === 1 ? '' : 's' ?></strong><br>
            <?= htmlspecialchars(implode(', ', array_slice($places, 0, 3))) ?><?= count($places) > 3 ? '…' : '' ?>
          </div>
          <?php if ($badStops): ?>
            <div class="stop-warn">⚠ <?= count($badStops) ?> of these are barangay names, not route stops. Click Edit and type the real stops.</div>
          <?php endif; ?>
        </td>
        <td class="td"><?= htmlspecialchars($r['assigned_by'] ?? '—') ?></td>
        <td class="td" style="white-space:nowrap;">
          <button class="btn btn-sm" style="background:#f0f4f8;color:#333;"
                  onclick='openModal(<?= htmlspecialchars(json_encode($payload), ENT_QUOTES) ?>)'>Edit</button>
          <form method="POST" style="display:inline" onsubmit="return confirm('Delete this assignment?')">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="assignment_id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="keep_filter" value="<?= htmlspecialchars($filter) ?>">
            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- ADD / EDIT MODAL -->
<div class="modal-overlay" id="scheduleModal">
  <div class="modal" style="max-width:560px;max-height:92vh;overflow-y:auto;">
    <div class="modal-header" id="modalTitle">Add Assignment</div>
    <form method="POST" id="scheduleForm" onsubmit="return validateForm()">
      <input type="hidden" name="action" id="fAction" value="create">
      <input type="hidden" name="assignment_id" id="fId">
      <input type="hidden" name="keep_filter" value="<?= htmlspecialchars($filter) ?>">

      <div class="modal-body">
        <div class="form-group">
          <label>Driver</label>
          <select name="driver_id" id="fDriver" class="form-control">
            <option value="">Unassigned (not visible to any driver)</option>
            <?php foreach ($drivers as $d): ?>
              <option value="<?= (int)$d['id'] ?>">
                <?= htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) ?><?= $d['is_suspended'] ? ' (suspended)' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="hint">Which barangays this driver covers is set on the Driver Barangays page.</div>
        </div>

        <div class="form-group">
          <label>Collection type <span class="req">*</span></label>
          <select name="collection_type" id="fType" class="form-control" required>
            <?php foreach ($TYPES as $k => $label): ?>
              <option value="<?= $k ?>"><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label>Cluster</label>
          <select name="cluster_id" id="fCluster" class="form-control">
            <option value="">No cluster</option>
            <?php foreach ($clusters as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="hint">The cluster's barangays count as the driver's assigned barangays automatically. They are not added to the route stops.</div>
        </div>

        <div class="form-group">
          <label>Weeks <span class="req">*</span></label>
          <div class="checks">
            <label><input type="checkbox" id="everyWeek" onchange="toggleEvery(this)"> Every week</label>
            <?php for ($w = 1; $w <= 4; $w++): ?>
              <label><input type="checkbox" name="weeks[]" value="<?= $w ?>" onchange="syncEvery()"> Week <?= $w ?></label>
            <?php endfor; ?>
          </div>
          <div class="hint">Week 1 = days 1-7, Week 2 = 8-14, Week 3 = 15-21, Week 4 = 22 to end of month.</div>
        </div>

        <div class="form-group">
          <label>Days <span class="req">*</span></label>
          <div class="checks">
            <?php foreach ($DAYS as $d): ?>
              <label><input type="checkbox" name="days[]" value="<?= $d ?>"> <?= $d ?></label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="form-group">
          <label>Route stops <span class="req">*</span> (one per line, in the order the driver visits them)</label>
          <textarea name="places" id="fPlaces" class="form-control" style="min-height:150px;" placeholder="Market&#10;Quezon St.&#10;Highway"></textarea>
          <div class="hint">These become the driver's checklist. The driver ticks each stop and submits the report to you.</div>
        </div>

        <div class="form-group">
          <label>Time range</label>
          <input type="text" name="time_range" id="fTime" class="form-control" placeholder="e.g. 7:00 AM - 11:00 AM" maxlength="50">
        </div>

        <div class="form-group">
          <label>Notes</label>
          <textarea name="notes" id="fNotes" class="form-control" style="min-height:70px;" placeholder="Optional notes for the driver"></textarea>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn" style="background:#f0f4f8;color:#333;" onclick="closeModal()">Cancel</button>
        <button type="submit" id="submitBtn" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
const $ = id => document.getElementById(id);

function setChecks(name, values) {
  document.querySelectorAll('input[name="' + name + '[]"]').forEach(c => c.checked = values.includes(c.value));
}
function syncEvery() {
  const all = [...document.querySelectorAll('input[name="weeks[]"]')];
  $('everyWeek').checked = all.every(c => c.checked);
}
function toggleEvery(box) {
  document.querySelectorAll('input[name="weeks[]"]').forEach(c => c.checked = box.checked);
}
function openModal(e) {
  const edit = !!e;
  $('modalTitle').textContent = edit ? 'Edit Assignment' : 'Add Assignment';
  $('submitBtn').textContent = edit ? 'Update' : 'Add Assignment';
  $('fAction').value = edit ? 'update' : 'create';
  $('fId').value = edit ? e.id : '';
  $('fDriver').value = edit && e.driver_id ? e.driver_id : '';
  $('fType').value = edit ? e.collection_type : 'residual';
  $('fCluster').value = edit && e.cluster_id ? e.cluster_id : '';
  setChecks('weeks', edit ? e.weeks.map(String) : []);
  setChecks('days', edit ? e.days : []);
  syncEvery();
  $('fTime').value = edit ? e.time_range : '';
  $('fPlaces').value = edit ? e.places : '';
  $('fNotes').value = edit ? e.notes : '';
  $('scheduleModal').classList.add('open');
}
function closeModal() { $('scheduleModal').classList.remove('open'); }
function validateForm() {
  if (!document.querySelector('input[name="weeks[]"]:checked')) { alert('Pick at least one week.'); return false; }
  if (!document.querySelector('input[name="days[]"]:checked')) { alert('Pick at least one day.'); return false; }
  if ($('fPlaces').value.trim() === '') { alert('Enter at least one route stop.'); return false; }
  return true;
}
$('scheduleModal').addEventListener('click', ev => { if (ev.target === ev.currentTarget) closeModal(); });
document.addEventListener('keydown', ev => { if (ev.key === 'Escape') closeModal(); });

// ---- tick several assignments and delete them together
const bulkBar = $('bulkBar'), bulkCount = $('bulkCount'), chkAll = $('chkAll');
const rowChecks = () => [...document.querySelectorAll('.row-check')];
function updateBulk() {
  const all = rowChecks(), n = all.filter(c => c.checked).length;
  bulkCount.textContent = n;
  bulkBar.style.display = n ? 'flex' : 'none';
  chkAll.checked = n > 0 && n === all.length;
  chkAll.indeterminate = n > 0 && n < all.length;
}
chkAll.addEventListener('change', () => { rowChecks().forEach(c => c.checked = chkAll.checked); updateBulk(); });
rowChecks().forEach(c => c.addEventListener('change', updateBulk));
function confirmBulk() {
  const n = rowChecks().filter(c => c.checked).length;
  return n > 0 && confirm('Delete ' + n + ' selected assignment' + (n === 1 ? '' : 's') + '? This cannot be undone.');
}
</script>

<?php include '../includes/admin_footer.php'; ?>
