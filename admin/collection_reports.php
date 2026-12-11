<?php
session_start();
require_once '../includes/db.php';
requireAdminLogin();
date_default_timezone_set('Asia/Manila');

$page_title = 'Collection Reports';
$active_nav = 'schedule';

$TYPES = [
    'residual'          => 'Residual',
    'biodegradable'     => 'Biodegradable (Malata)',
    'non_biodegradable' => 'Non-Biodegradable (Dili Malata)',
    'recyclable'        => 'Recyclable (Magamit pa)',
    'special'           => 'Special (Makahilo)',
];

function log_activity($conn, $text) {
    $s = $conn->prepare("INSERT INTO activity_log (action) VALUES (?)");
    $s->bind_param('s', $text);
    $s->execute();
}
function current_admin_name() {
    foreach (['admin_name', 'admin_username', 'username', 'full_name', 'name'] as $k) {
        if (!empty($_SESSION[$k])) return mb_substr((string)$_SESSION[$k], 0, 100);
    }
    return 'Admin';
}

// ------------------------------------------------------------ actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['submission_id'] ?? 0);

    if ($action === 'reviewed' && $id) {
        $by = current_admin_name();
        $s = $conn->prepare("UPDATE schedule_submission SET reviewed_at = NOW(), reviewed_by = ? WHERE id = ?");
        $s->bind_param('si', $by, $id);
        $s->execute();
        $_SESSION['flash'] = 'Marked as reviewed.';
    } elseif ($action === 'reopen' && $id) {
        // Deleting the submission unlocks the driver's checklist for today.
        $o = $conn->prepare("SELECT driver_id FROM schedule_submission WHERE id = ?");
        $o->bind_param('i', $id);
        $o->execute();
        $old = $o->get_result()->fetch_assoc();
        if ($old) {
            $d = $conn->prepare("DELETE FROM schedule_submission WHERE id = ?");
            $d->bind_param('i', $id);
            $d->execute();
            $n = $conn->prepare("UPDATE driver SET schedule_updated_at = NOW() WHERE id = ?");
            $n->bind_param('i', $old['driver_id']);
            $n->execute();
            log_activity($conn, "Collection report #$id reopened so the driver can edit and resubmit");
            $_SESSION['flash'] = 'Report reopened. The driver can edit the stops and submit again.';
        }
    }
    $qs = $_POST['qs'] ?? '';
    header('Location: collection_reports.php' . ($qs !== '' ? '?' . $qs : ''));
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ------------------------------------------------------------ filters
$all    = isset($_GET['all']);
$date   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
$driver = (int)($_GET['driver'] ?? 0);

$where = [];
if (!$all)   $where[] = "s.submit_date = '" . $conn->real_escape_string($date) . "'";
if ($driver) $where[] = 's.driver_id = ' . $driver;
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// cluster_name lists ALL clusters of the assignment (comma separated).
$rows = $conn->query(
    "SELECT s.*, d.first_name, d.last_name, a.collection_type,
            (SELECT GROUP_CONCAT(c.name ORDER BY c.id SEPARATOR ', ')
               FROM schedule_assignment_cluster sc JOIN cluster c ON c.id = sc.cluster_id
              WHERE sc.assignment_id = a.id) AS cluster_name
     FROM schedule_submission s
     JOIN driver d ON d.id = s.driver_id
     LEFT JOIN schedule_assignment a ON a.id = s.assignment_id
     $whereSql
     ORDER BY s.submitted_at DESC
     LIMIT 300"
)->fetch_all(MYSQLI_ASSOC);

$drivers = $conn->query("SELECT id, first_name, last_name FROM driver WHERE is_verified = 1 ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);
$qs = $_SERVER['QUERY_STRING'] ?? '';

include '../includes/admin_header.php';
?>

<style>
.toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}
.toolbar form{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:0}
.toolbar .btn{height:44px;padding:0 20px;display:inline-flex;align-items:center;justify-content:center;white-space:nowrap;box-sizing:border-box;text-decoration:none}
.toolbar .form-control{height:44px;margin:0;box-sizing:border-box}
.toolbar .chk{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:700;margin:0;white-space:nowrap}
.rt{width:100%;border-collapse:collapse}
.rt thead tr{border-bottom:2px solid #e0e8f4}
.th{padding:14px 16px;font-size:12px;font-weight:800;color:#6b7a99;text-align:left;white-space:nowrap;vertical-align:middle}
.td{padding:14px 16px;vertical-align:middle}
.rt tbody tr{border-bottom:1px solid #f0f4f8}
.acts{display:flex;gap:6px;align-items:center}
.acts form{margin:0}
.pill{display:inline-block;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:800;white-space:nowrap}
.pill-ok{background:#e8f5e9;color:#2e7d32}
.pill-part{background:#fff3cd;color:#856404}
.pill-new{background:#e3f2fd;color:#1565c0}
.pill-rev{background:#eceff1;color:#607d8b}
details summary{cursor:pointer;font-size:12px;color:#1a73e8;font-weight:700}
.plist{font-size:12px;color:#555;margin:6px 0 0;white-space:pre-line}
.cluster-cell{max-width:200px;line-height:1.5}
</style>

<?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<div class="toolbar">
  <form method="GET">
    <input type="date" name="date" value="<?= htmlspecialchars($date) ?>" class="form-control" style="max-width:170px;">
    <select name="driver" class="form-control" style="min-width:200px;max-width:240px;">
      <option value="0">All drivers</option>
      <?php foreach ($drivers as $d): ?>
        <option value="<?= (int)$d['id'] ?>" <?= $driver === (int)$d['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <label class="chk">
      <input type="checkbox" name="all" value="1" <?= $all ? 'checked' : '' ?>> All dates
    </label>
    <button type="submit" class="btn btn-primary">Filter</button>
  </form>
  <a href="schedule.php" class="btn btn-primary">Back to Schedule</a>
</div>

<div class="card" style="overflow-x:auto;">
  <table class="rt">
    <thead>
      <tr>
        <?php foreach (['Date', 'Driver', 'Collection', 'Clusters', 'Stops', 'Submitted', 'Status', 'Actions'] as $h): ?>
          <th class="th"><?= $h ?></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="8" style="text-align:center;padding:40px;color:#aaa;">No collection reports for this filter.</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r):
          $complete = (int)$r['done_count'] === (int)$r['total_count'];
      ?>
      <tr>
        <td class="td" style="white-space:nowrap;"><?= htmlspecialchars(date('M d, Y', strtotime($r['submit_date']))) ?></td>
        <td class="td" style="font-weight:700;"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
        <td class="td"><?= htmlspecialchars($TYPES[$r['collection_type']] ?? ($r['collection_type'] ?? '—')) ?></td>
        <td class="td cluster-cell"><?= htmlspecialchars($r['cluster_name'] ?? '—') ?></td>
        <td class="td">
          <span class="pill <?= $complete ? 'pill-ok' : 'pill-part' ?>"><?= (int)$r['done_count'] ?>/<?= (int)$r['total_count'] ?> collected</span>
          <details style="margin-top:6px;">
            <summary>View stops</summary>
            <div class="plist"><strong style="color:#2e7d32;">Collected</strong>
<?= htmlspecialchars($r['done_places'] ?: '—') ?></div>
            <?php if (trim((string)$r['missed_places']) !== ''): ?>
            <div class="plist"><strong style="color:#d93025;">Not collected</strong>
<?= htmlspecialchars($r['missed_places']) ?></div>
            <?php endif; ?>
            <?php if (trim((string)$r['driver_note']) !== ''): ?>
            <div class="plist"><strong>Driver note</strong>
<?= htmlspecialchars($r['driver_note']) ?></div>
            <?php endif; ?>
          </details>
        </td>
        <td class="td" style="white-space:nowrap;font-size:13px;"><?= htmlspecialchars(date('g:i A', strtotime($r['submitted_at']))) ?></td>
        <td class="td">
          <?php if ($r['reviewed_at']): ?>
            <span class="pill pill-rev">Reviewed<?= $r['reviewed_by'] ? ' by ' . htmlspecialchars($r['reviewed_by']) : '' ?></span>
          <?php else: ?>
            <span class="pill pill-new">New</span>
          <?php endif; ?>
        </td>
        <td class="td" style="white-space:nowrap;">
          <div class="acts">
            <?php if (!$r['reviewed_at']): ?>
            <form method="POST">
              <input type="hidden" name="action" value="reviewed">
              <input type="hidden" name="submission_id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="qs" value="<?= htmlspecialchars($qs) ?>">
              <button type="submit" class="btn btn-sm btn-success">Mark reviewed</button>
            </form>
            <?php endif; ?>
            <form method="POST" onsubmit="return confirm('Reopen this report? The driver will be able to edit the stops and submit again.')">
              <input type="hidden" name="action" value="reopen">
              <input type="hidden" name="submission_id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="qs" value="<?= htmlspecialchars($qs) ?>">
              <button type="submit" class="btn btn-sm" style="background:#f0f4f8;color:#333;">Reopen</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include '../includes/admin_footer.php'; ?>
