<?php
session_start();
require_once '../includes/db.php';
requireAdminLogin();

$page_title = 'Driver Barangays';
$active_nav = 'schedule';

$BARANGAYS = [
    'Bito','Bolila','Buhangin','Culaman','Datu Danwata','Demoloc','Felis','Fishing Village',
    'Kibalatong','Kidalapong','Kilalag','Kinangan','Lacaron','Lagumit','Lais','Little Baguio',
    'Macol','Mana','Manuel Peralta','New Argao','Pangaleon','Pangian','Pinalpalan','Poblacion',
    'Sangay','Talogoy','Tical','Ticulon','Tingolo','Tubalan',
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

// ------------------------------------------------------------ save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_coverage') {
    $driverId = (int)($_POST['driver_id'] ?? 0);
    $s = $conn->prepare("SELECT first_name, last_name FROM driver WHERE id = ? AND is_verified = 1 LIMIT 1");
    $s->bind_param('i', $driverId);
    $s->execute();
    $drv = $s->get_result()->fetch_assoc();

    if (!$drv) {
        $_SESSION['flash_err'] = 'Driver not found.';
    } else {
        $posted = array_map('strval', (array)($_POST['barangays'] ?? []));
        $chosen = array_values(array_intersect($BARANGAYS, $posted)); // only real barangays
        $by = current_admin_name();
        try {
            $conn->begin_transaction();
            $del = $conn->prepare("DELETE FROM driver_coverage WHERE driver_id = ?");
            $del->bind_param('i', $driverId);
            $del->execute();
            $ins = $conn->prepare("INSERT INTO driver_coverage (driver_id, barangay, assigned_by) VALUES (?,?,?)");
            foreach ($chosen as $b) {
                $ins->bind_param('iss', $driverId, $b, $by);
                $ins->execute();
            }
            $conn->commit();
            log_activity($conn, 'Barangays updated for driver ' . $drv['first_name'] . ' ' . $drv['last_name']
                . ': ' . (count($chosen) ? implode(', ', $chosen) : 'none (cluster barangays only)'));
            $_SESSION['flash'] = 'Barangays saved. Only residents of the assigned barangays can see this driver\'s truck.';
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('driver_barangays save failed: ' . $e->getMessage());
            $_SESSION['flash_err'] = 'Could not save. Did you run the SQL for driver_coverage?';
        }
    }
    header('Location: driver_barangays.php');
    exit;
}

$flash    = $_SESSION['flash'] ?? null;
$flashErr = $_SESSION['flash_err'] ?? null;
unset($_SESSION['flash'], $_SESSION['flash_err']);

// ------------------------------------------------------------ data
$drivers = $conn->query(
    "SELECT id, first_name, last_name, is_suspended FROM driver WHERE is_verified = 1 ORDER BY first_name, last_name"
)->fetch_all(MYSQLI_ASSOC);

$total = [];   // everything the app uses (clusters + manual)
foreach ($conn->query("SELECT driver_id, barangay FROM driver_barangay")->fetch_all(MYSQLI_ASSOC) as $r) {
    $total[(int)$r['driver_id']][] = $r['barangay'];
}
$manual = [];  // assigned on this page
foreach ($conn->query("SELECT driver_id, barangay FROM driver_coverage")->fetch_all(MYSQLI_ASSOC) as $r) {
    $manual[(int)$r['driver_id']][] = $r['barangay'];
}

// Clusters assigned to each driver (all clusters across all of the driver's assignments)
$driverClusters = [];
foreach ($conn->query(
    "SELECT DISTINCT a.driver_id, c.id, c.name
     FROM schedule_assignment a
     JOIN schedule_assignment_cluster sc ON sc.assignment_id = a.id
     JOIN cluster c ON c.id = sc.cluster_id
     WHERE a.driver_id IS NOT NULL
     ORDER BY c.id"
)->fetch_all(MYSQLI_ASSOC) as $r) {
    $driverClusters[(int)$r['driver_id']][] = $r['name'];
}

$resCounts = [];
foreach ($conn->query("SELECT barangay, COUNT(*) AS n FROM resident GROUP BY barangay")->fetch_all(MYSQLI_ASSOC) as $r) {
    $resCounts[$r['barangay']] = (int)$r['n'];
}

$coveredAll = [];
foreach ($total as $list) foreach ($list as $b) $coveredAll[$b] = true;
$uncovered = array_values(array_filter($BARANGAYS, fn($b) => empty($coveredAll[$b])));

$js = [];
foreach ($drivers as $d) {
    $id = (int)$d['id'];
    $m  = array_values(array_intersect($BARANGAYS, $manual[$id] ?? []));
    $t  = array_values(array_intersect($BARANGAYS, $total[$id] ?? []));
    $js[$id] = [
        'name'     => $d['first_name'] . ' ' . $d['last_name'],
        'manual'   => $m,
        'derived'  => array_values(array_diff($t, $m)),
        'clusters' => $driverClusters[$id] ?? [],
    ];
}

include '../includes/admin_header.php';
?>

<style>
.toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}
.toolbar .note{font-size:13px;color:#6b7a99;font-weight:600;max-width:680px;line-height:1.5}
.toolbar .btn{height:44px;padding:0 20px;display:inline-flex;align-items:center;justify-content:center;white-space:nowrap;box-sizing:border-box;text-decoration:none}
.dt{width:100%;border-collapse:collapse}
.dt thead tr{border-bottom:2px solid #e0e8f4}
.th{padding:14px 16px;font-size:12px;font-weight:800;color:#6b7a99;text-align:left;white-space:nowrap;vertical-align:middle}
.td{padding:14px 16px;vertical-align:middle}
.dt tbody tr{border-bottom:1px solid #f0f4f8}
.chip{display:inline-block;padding:3px 9px;border-radius:14px;font-size:11.5px;font-weight:700;margin:2px 3px 2px 0}
.chip-g{background:#e8f5e9;color:#2e7d32}
.chip-b{background:#eceff1;color:#455a64}
.bgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px 14px}
.bgrid label{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;margin:0;cursor:pointer}
.bgrid input{width:16px;height:16px;accent-color:#1a73e8}
.bgrid label.lock{color:#90a4ae;cursor:not-allowed}
@media(max-width:600px){.bgrid{grid-template-columns:repeat(2,1fr)}}
.alert-warn{background:#fff8e1;color:#7a5b00;border:1px solid #ffe082}
</style>

<?php if ($flash): ?><div class="alert alert-success"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-error"><?= htmlspecialchars($flashErr) ?></div><?php endif; ?>

<?php if ($uncovered): ?>
<div class="alert alert-warn">
  <strong>No driver assigned yet:</strong>
  <?php foreach ($uncovered as $b): ?>
    <span class="chip" style="background:#fff;border:1px solid #ffe082;"><?= htmlspecialchars($b) ?><?= !empty($resCounts[$b]) ? ' (' . $resCounts[$b] . ' resident' . ($resCounts[$b] > 1 ? 's' : '') . ')' : '' ?></span>
  <?php endforeach; ?>
  <div style="font-size:12px;margin-top:4px;">Residents of these barangays cannot see any truck.</div>
</div>
<?php endif; ?>

<div class="toolbar">
  <div class="note">
    A driver's live location is shown ONLY to residents whose registered barangay is in the driver's list.
    Barangays from the driver's clusters (Schedule page) count automatically; add extra ones here.
  </div>
  <a href="schedule.php" class="btn btn-primary">Back to Schedule</a>
</div>

<div class="card" style="overflow-x:auto;">
  <table class="dt">
    <thead>
      <tr>
        <th class="th">Driver</th>
        <th class="th">Clusters assigned</th>
        <th class="th">Barangays assigned</th>
        <th class="th">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$drivers): ?>
        <tr><td colspan="4" style="text-align:center;padding:40px;color:#aaa;">No approved drivers yet.</td></tr>
      <?php endif; ?>
      <?php foreach ($drivers as $d): $id = (int)$d['id']; ?>
      <tr>
        <td class="td" style="font-weight:700;">
          <?= htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) ?>
          <?php if ($d['is_suspended']): ?><span style="color:#d93025;font-size:11px;"> (suspended)</span><?php endif; ?>
        </td>
        <td class="td">
          <?php foreach ($js[$id]['clusters'] as $cn): ?><span class="chip chip-b"><?= htmlspecialchars($cn) ?></span><?php endforeach; ?>
          <?php if (!$js[$id]['clusters']): ?><span style="color:#bbb;">—</span><?php endif; ?>
        </td>
        <td class="td">
          <?php foreach ($js[$id]['manual'] as $b): ?><span class="chip chip-g"><?= htmlspecialchars($b) ?></span><?php endforeach; ?>
          <?php if (!$js[$id]['manual']): ?><span style="color:#bbb;">—</span><?php endif; ?>
        </td>
        <td class="td" style="white-space:nowrap;">
          <button class="btn btn-sm btn-primary" onclick="openCov(<?= $id ?>)">Edit barangays</button>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="modal-overlay" id="covModal">
  <div class="modal" style="max-width:600px;max-height:92vh;overflow-y:auto;">
    <div class="modal-header" id="covTitle">Edit barangays</div>
    <form method="POST">
      <input type="hidden" name="action" value="save_coverage">
      <input type="hidden" name="driver_id" id="covDriver">
      <div class="modal-body">
        <div style="font-size:12px;color:#6b7a99;font-weight:600;margin-bottom:10px;">
          Greyed boxes come from the driver's clusters and are changed on the Schedule page.
        </div>
        <div class="bgrid" id="covGrid">
          <?php foreach ($BARANGAYS as $b): ?>
            <label><input type="checkbox" name="barangays[]" value="<?= htmlspecialchars($b) ?>"> <?= htmlspecialchars($b) ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn" style="background:#f0f4f8;color:#333;" onclick="closeCov()">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
const DRIVERS = <?= json_encode($js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
function openCov(id) {
  const d = DRIVERS[id];
  document.getElementById('covTitle').textContent = 'Barangays for ' + d.name;
  document.getElementById('covDriver').value = id;
  document.querySelectorAll('#covGrid label').forEach(l => {
    const cb = l.querySelector('input');
    const derived = d.derived.includes(cb.value);
    cb.checked = derived || d.manual.includes(cb.value);
    cb.disabled = derived;
    l.classList.toggle('lock', derived);
  });
  document.getElementById('covModal').classList.add('open');
}
function closeCov() { document.getElementById('covModal').classList.remove('open'); }
document.getElementById('covModal').addEventListener('click', e => { if (e.target === e.currentTarget) closeCov(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeCov(); });
</script>

<?php include '../includes/admin_footer.php'; ?>
