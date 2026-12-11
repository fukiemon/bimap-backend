<?php
// GET /api/get_truck_location.php
//
// LOGGED-IN RESIDENT (Authorization: Bearer <token>):
//   -> trucks of verified drivers that cover THIS resident's barangay
//      (table driver_barangay, exact match, no text searching).
// GUEST (no Authorization header): every truck of a verified driver.
//
// Response: {"success":true,"covered":bool,"trucks":[{truck_id, driver_name,
//   barangay, latitude, longitude, is_tracking, age_seconds, updated_at}]}
//   covered = false means NO verified driver is assigned to the resident's
//   barangay at all (different from "driver exists but is offline").

require_once __DIR__ . '/../includes/api_helpers.php';

const TRUCK_VISIBLE_SECONDS = 600; // 10 minutes

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Method not allowed. Use GET.', 405);
}

$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($authHeader === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) {
        if (strtolower($k) === 'authorization') { $authHeader = $v; break; }
    }
}
$isGuest = trim($authHeader) === '';

$barangay = '';
if (!$isGuest) {
    $auth = require_auth();
    if ($auth['user_type'] !== 'resident') {
        json_error('Only residents can use this endpoint.', 403);
    }
    $residentId = (int) $auth['user_id'];

    $stmt = $conn->prepare("SELECT barangay FROM resident WHERE id = ?");
    $stmt->bind_param('i', $residentId);
    $stmt->execute();
    $resident = $stmt->get_result()->fetch_assoc();
    $barangay = trim($resident['barangay'] ?? '');

    if ($barangay === '') {
        json_ok(['covered' => false, 'trucks' => []]);
    }
}

$select =
    "SELECT dl.driver_id,
            d.first_name,
            d.location,
            (SELECT GROUP_CONCAT(b2.barangay ORDER BY b2.barangay SEPARATOR ', ')
               FROM driver_barangay b2 WHERE b2.driver_id = d.id) AS covers,
            dl.latitude,
            dl.longitude,
            dl.is_tracking,
            dl.updated_at,
            TIMESTAMPDIFF(SECOND, dl.updated_at, NOW()) AS age_seconds
     FROM driver_location dl
     JOIN driver d ON d.id = dl.driver_id";

$covered = true;

if ($isGuest) {
    $rows = $conn->query($select . "
         WHERE d.is_verified = 1
           AND TIMESTAMPDIFF(SECOND, dl.updated_at, NOW()) <= " . TRUCK_VISIBLE_SECONDS . "
         ORDER BY dl.updated_at DESC")
         ->fetch_all(MYSQLI_ASSOC);
} else {
    // Does any verified driver cover this barangay at all?
    $c = $conn->prepare(
        "SELECT COUNT(*) AS n
         FROM driver_barangay db JOIN driver d ON d.id = db.driver_id
         WHERE db.barangay = ? AND d.is_verified = 1"
    );
    $c->bind_param('s', $barangay);
    $c->execute();
    $covered = ((int) ($c->get_result()->fetch_assoc()['n'] ?? 0)) > 0;

    $stmt = $conn->prepare(
        $select . "
         JOIN driver_barangay db ON db.driver_id = d.id
         WHERE d.is_verified = 1
           AND db.barangay = ?
           AND TIMESTAMPDIFF(SECOND, dl.updated_at, NOW()) <= " . TRUCK_VISIBLE_SECONDS . "
         ORDER BY dl.updated_at DESC"
    );
    $stmt->bind_param('s', $barangay);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$trucks = array_map(function ($r) {
    return [
        'truck_id'    => (string) $r['driver_id'],
        'driver_name' => $r['first_name'],
        'barangay'    => $r['covers'] ?: $r['location'],
        'latitude'    => (float) $r['latitude'],
        'longitude'   => (float) $r['longitude'],
        'is_tracking' => (bool) $r['is_tracking'],
        'age_seconds' => (int) $r['age_seconds'],
        'updated_at'  => $r['updated_at'],
    ];
}, $rows);

json_ok(['covered' => $covered, 'trucks' => $trucks]);
