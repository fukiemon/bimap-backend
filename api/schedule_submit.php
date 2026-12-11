<?php
// POST /api/schedule_submit.php  (auth: logged-in driver)
//   body: {"assignment_id": 12, "note": "optional"}
//   -> sends today's ticked stops of ONE assignment to the admin.
//   After this, the stops are locked for today (admin can reopen).

require_once __DIR__ . '/../includes/api_helpers.php';

date_default_timezone_set('Asia/Manila');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed. Use POST.', 405);
}

$auth = require_auth();
if (($auth['user_type'] ?? '') !== 'driver') {
    json_error('Only drivers can submit a collection report.', 403);
}
$driverId = (int)$auth['user_id'];

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;

$assignmentId = (int)($in['assignment_id'] ?? 0);
$note         = mb_substr(trim((string)($in['note'] ?? '')), 0, 255);
if (!$assignmentId) {
    json_error('assignment_id is required.', 422);
}

// The assignment must belong to this driver.
// cluster_name lists ALL clusters of the assignment (comma separated).
$s = $conn->prepare(
    "SELECT a.places, a.weeks, a.days, a.collection_type,
            (SELECT GROUP_CONCAT(c.name ORDER BY c.id SEPARATOR ', ')
               FROM schedule_assignment_cluster sc JOIN cluster c ON c.id = sc.cluster_id
              WHERE sc.assignment_id = a.id) AS cluster_name
     FROM schedule_assignment a
     WHERE a.id = ? AND a.driver_id = ? LIMIT 1"
);
$s->bind_param('ii', $assignmentId, $driverId);
$s->execute();
$a = $s->get_result()->fetch_assoc();
if (!$a) {
    json_error('Assignment not found.', 404);
}

// Must be scheduled today (same week rule as the app: days 22+ are week 4).
$week = min(4, intdiv((int)date('j') - 1, 7) + 1);
$days = array_map('trim', explode(',', (string)$a['days']));
$wks  = array_map('intval', array_filter(explode(',', (string)$a['weeks']), 'strlen'));
if (!in_array(date('l'), $days, true) || !in_array($week, $wks, true)) {
    json_error('This assignment is not scheduled for today.', 422);
}

$today = date('Y-m-d');

// Already sent?
$e = $conn->prepare("SELECT id FROM schedule_submission WHERE assignment_id = ? AND submit_date = ? LIMIT 1");
$e->bind_param('is', $assignmentId, $today);
$e->execute();
if ($e->get_result()->fetch_assoc()) {
    json_error('You already submitted this collection today.', 409);
}

// Today's ticked stops.
$places = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$a['places'])), 'strlen'));
$c = $conn->prepare(
    "SELECT place_name FROM schedule_place_check
     WHERE assignment_id = ? AND driver_id = ? AND check_date = ?"
);
$c->bind_param('iis', $assignmentId, $driverId, $today);
$c->execute();
$checked = array_column($c->get_result()->fetch_all(MYSQLI_ASSOC), 'place_name');

$done   = array_values(array_filter($places, fn($p) => in_array($p, $checked, true)));
$missed = array_values(array_filter($places, fn($p) => !in_array($p, $checked, true)));

if (!$done) {
    json_error('Tick at least one stop before submitting.', 422);
}

$doneText   = implode("\n", $done);
$missedText = implode("\n", $missed);
$doneN      = count($done);
$totalN     = count($places);

$i = $conn->prepare(
    "INSERT INTO schedule_submission
        (assignment_id, driver_id, submit_date, done_count, total_count, done_places, missed_places, driver_note)
     VALUES (?,?,?,?,?,?,?,?)"
);
$i->bind_param('iisiisss', $assignmentId, $driverId, $today, $doneN, $totalN, $doneText, $missedText, $note);
$i->execute();

// Activity log line for the admin dashboard.
$n = $conn->prepare("SELECT first_name, last_name FROM driver WHERE id = ?");
$n->bind_param('i', $driverId);
$n->execute();
$d = $n->get_result()->fetch_assoc();
$name = trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? ''));
$text = "$name submitted a collection report: {$a['collection_type']}"
      . ($a['cluster_name'] ? " - {$a['cluster_name']}" : '')
      . " ($doneN/$totalN stops)";
$l = $conn->prepare("INSERT INTO activity_log (action) VALUES (?)");
$l->bind_param('s', $text);
$l->execute();

json_ok([
    'assignment_id' => $assignmentId,
    'submitted'     => true,
    'done_count'    => $doneN,
    'total_count'   => $totalN,
    'message'       => 'Collection report sent to the admin.',
]);
