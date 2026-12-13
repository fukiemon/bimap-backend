<?php
// includes/landing_helpers.php
// Reads the editable landing-page content (managed in admin/landing_content.php).
// Requires includes/db.php to be loaded first ($conn).
// Every function falls back to safe defaults, so the landing page still renders
// if the new tables are missing or empty.

if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

function landing_rows(string $sql): array {
    global $conn;
    try {
        return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log('landing_rows: ' . $e->getMessage());
        return [];
    }
}

// key => value. Defaults are used for any key not found in site_setting.
function landing_settings(): array {
    global $conn;
    $s = [
        'mayor_name'         => 'Hon. Benjamin P. Bautista Jr.',
        'mayor_title'        => 'Municipal Mayor of Malita',
        'mayor_photo'        => 'https://malita.gov.ph/wp-content/uploads/2026/01/mayor-300x296.jpg',
        'mayor_message'      => '',
        'menro_head_name'    => 'Roberto A. Daligdig',
        'menro_head_title'   => 'Municipal Environment & Natural Resources Officer',
        'menro_head_photo'   => '',
        'menro_hours'        => 'Mon – Fri | 8:00 AM – 5:00 PM',
        'menro_vision'       => '',
        'menro_mission'      => '',
        'hall_address'       => 'Barangay Poblacion, Malita, Davao Occidental 8012',
        'hall_email'         => 'info@malita.gov.ph',
        'vice_mayor_phone'   => '',
        'admin_office_phone' => '',
        'contacts_as_of'     => '',
    ];
    try {
        $r = $conn->query("SELECT setting_key, setting_value FROM site_setting");
        while ($row = $r->fetch_assoc()) {
            $s[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        error_log('landing_settings: ' . $e->getMessage());
    }
    return $s;
}

// $kind = 'services' or 'hotlines'
function landing_offices(string $kind): array {
    $col = ($kind === 'hotlines') ? 'show_in_hotlines' : 'show_in_services';
    return landing_rows("SELECT * FROM landing_office WHERE $col = 1 ORDER BY sort_order, id");
}

// One office by its code (e.g. 'menro', 'agriculture'). Never returns null.
function landing_office(string $code): array {
    global $conn;
    $blank = ['phone' => '', 'phone2' => '', 'email' => ''];
    try {
        $st = $conn->prepare("SELECT * FROM landing_office WHERE code = ?");
        $st->bind_param('s', $code);
        $st->execute();
        return $st->get_result()->fetch_assoc() ?: $blank;
    } catch (Throwable $e) {
        error_log('landing_office: ' . $e->getMessage());
        return $blank;
    }
}

function landing_staff(): array {
    return landing_rows("SELECT * FROM landing_staff ORDER BY sort_order, id");
}

// Returns [featuredRowOrNull, otherRows]
function landing_news(): array {
    $featured = null;
    $list = [];
    foreach (landing_rows("SELECT * FROM landing_news ORDER BY sort_order, id") as $row) {
        if ($featured === null && (int)$row['is_featured'] === 1) $featured = $row;
        else $list[] = $row;
    }
    return [$featured, $list];
}
