<?php
// GET /api/driver_location.php  (auth: any logged-in resident or driver)
//   Optional query: ?barangay=Poblacion -> only trucks that cover that barangay
//   (exact match on driver_barangay). Returns trucks currently collecting.
// Truck locations are WRITTEN only by update_location.php.

require_once __DIR__ . '/../includes/api_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Method not allowed. Use GET.', 405);
}

require_auth();

$base =
    "SELECT dl.driver_id AS truck_id, dl.latitude, dl.longitude, dl.updated_at,
            d.first_name, d.last_name, d.location
     FROM driver_location dl
     JOIN driver d ON d.id = dl.driver_id";

$barangay = trim($_GET['barangay'] ?? '');
if ($barangay !== '') {
    $stmt = $conn->prepare(
        $base . "
         JOIN driver_barangay db ON db.driver_id = d.id
         WHERE dl.is_tracking = 1
           AND d.is_verified = 1
           AND TIMESTAMPDIFF(SECOND, dl.updated_at, NOW()) <= 30
           AND db.barangay = ?"
    );
    $stmt->bind_param('s', $barangay);
    $stmt->execute();
    $locations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} else {
    $locations = $conn->query(
        $base . "
         WHERE dl.is_tracking = 1
           AND d.is_verified = 1
           AND TIMESTAMPDIFF(SECOND, dl.updated_at, NOW()) <= 30"
    )->fetch_all(MYSQLI_ASSOC);
}

json_ok(['locations' => $locations]);
