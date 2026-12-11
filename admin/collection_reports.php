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

$rows = $conn->query(
    "SELECT s.*, d.first_name, d.last_name, a.collection_type, c.name AS cluster_name
     FROM schedule_submission s
     JOIN driver d ON d.id = s.driver_id
     LEFT JOIN schedule_assignment a ON a.id = s.assignment_id
     LEFT JOIN cluster c ON c.id = a.cluster_id
     $whereSql
     ORDER BY s.submitted_at DESC
     LIMIT 300"
)->fetch_all(MYSQLI_ASSOC);

$drivers = $conn->query("SELECT id, first_name, last_name FROM driver WHERE is_verified = 1 ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);
$qs = $_SERVER['QUERY_STRING'] ?? '';

include '../includes/admin_header.php';
?>

<style>
.pill{display:inline-block;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:800;white-space:nowrap}
.pill-ok{background:#e8f5e9;color:#2e7d32}
.pill-part{background:#fff3cd;color:#856404}
.pill-new{background:#e3f2fd;color:#1565c0}
.pill-rev{background:#eceff1;color:#607d8b}
details summary{cursor:pointer;font-size:12px;color:#1a73e8;font-weight:700}
.plist{font-size:12px;color:#555;margin:6px 0 0;white-space:pre-line}
</style>

<?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

<form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:18px;">
  <input type="date" name="date" value="<?= htmlspecialchars($date) ?>" class="form-control" style="max-width:170px;margin:0;">
  <select name="driver" class="form-control" style="max-width:240px;margin:0;">
    <option value="0">All drivers</option>
    <?php foreach ($drivers as $d): ?>
      <option value="<?= (int)$d['id'] ?>" <?= $driver === (int)$d['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) ?>
      </option>
    <?php endforeach; ?>
  </select>
  <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:700;margin:0;">
    <input type="checkbox" name="all" value="1" <?= $all ? 'checked' : '' ?>> All dates
  </label>
  <button type="submit" class="btn btn-primary">Filter</button>
</form>

<div class="card" style="overflow-x:auto;">
  <table style="width:100%;border-collapse:collapse;">
    <thead>
      <tr style="text-align:left;border-bottom:2px solid #e0e8f4;">
        <?php foreach (['Date', 'Driver', 'Collection', 'Cluster', 'Stops', 'Submitted', 'Status', 'Actions'] as $h): ?>
          <th style="padding:12px 16px;font-size:12px;color:#6b7a99;"><?= $h ?></th>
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
      <tr style="border-bottom:1px solid #f0f4f8;">
        <td style="padding:12px 16px;vertical-align:top;white-space:nowrap;"><?= htmlspecialchars(date('M d, Y', strtotime($r['submit_date']))) ?></td>
        <td style="padding:12px 16px;vertical-align:top;font-weight:700;"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
        <td style="padding:12px 16px;vertical-align:top;"><?= htmlspecialchars($TYPES[$r['collection_type']] ?? ($r['collection_type'] ?? '—')) ?></td>
        <td style="padding:12px 16px;vertical-align:top;"><?= htmlspecialchars($r['cluster_name'] ?? '—') ?></td>
        <td style="padding:12px 16px;vertical-align:top;">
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
        <td style="padding:12px 16px;vertical-align:top;white-space:nowrap;font-size:13px;"><?= htmlspecialchars(date('g:i A', strtotime($r['submitted_at']))) ?></td>
        <td style="padding:12px 16px;vertical-align:top;">
          <?php if ($r['reviewed_at']): ?>
            <span class="pill pill-rev">Reviewed<?= $r['reviewed_by'] ? ' by ' . htmlspecialchars($r['reviewed_by']) : '' ?></span>
          <?php else: ?>
            <span class="pill pill-new">New</span>
          <?php endif; ?>
        </td>
        <td style="padding:12px 16px;vertical-align:top;white-space:nowrap;">
          <?php if (!$r['reviewed_at']): ?>
          <form method="POST" style="display:inline">
            <input type="hidden" name="action" value="reviewed">
            <input type="hidden" name="submission_id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="qs" value="<?= htmlspecialchars($qs) ?>">
            <button type="submit" class="btn btn-sm btn-success">Mark reviewed</button>
          </form>
          <?php endif; ?>
          <form method="POST" style="display:inline" onsubmit="return confirm('Reopen this report? The driver will be able to edit the stops and submit again.')">
            <input type="hidden" name="action" value="reopen">
            <input type="hidden" name="submission_id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="qs" value="<?= htmlspecialchars($qs) ?>">
            <button type="submit" class="btn btn-sm" style="background:#f0f4f8;color:#333;">Reopen</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include '../includes/admin_footer.php'; ?>
