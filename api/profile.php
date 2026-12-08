<?php
// GET  /api/profile.php  -> the logged-in resident's or driver's own profile
// POST /api/profile.php  -> update profile info and/or picture
//   Body (all optional, only fields present are changed):
//     first_name, middle_name, last_name, name_extension, email, phone,
//     province, municipality, barangay, household_address   (resident AND driver),
//     license_number, license_photo_base64   (drivers only; edited freely, no re-approval)
//     profile_pic_base64            ("data:image/jpeg;base64,...")
//
//   middle_name and name_extension are optional. Send an empty string to
//   clear them (they are stored as NULL).
//
// Requires: Authorization: Bearer <token> (resident or driver)
//
// Residents: barangay must be one of the 30 barangays of Malita, and only one
// resident account is allowed per household (barangay + household address) -
// see household_helpers.php.
//
// Drivers: barangay + household_address are editable too. The driver's
// `location` text is rebuilt from them so it always matches what they see.
//
// Email matching is BINARY (case-sensitive), same as login/register.
//
// is_verified is intentionally NOT editable here.
//
// IMAGES: profile pictures and license photos are stored in the database as
// data URIs (not on disk, because Render wipes its disk). They are served to
// the app through api/media.php; the app still just reads "profile_pic_url"
// and "license_photo_url". Needs profile_pic and license_photo to be LONGTEXT.

require_once __DIR__ . '/../includes/api_helpers.php';
require_once __DIR__ . '/household_helpers.php';
require_once __DIR__ . '/media_helpers.php';

$auth = require_auth();
$userType = $auth['user_type']; // 'resident' or 'driver'
if (!in_array($userType, ['resident', 'driver'], true)) {
    json_error('Unrecognized account type.', 403);
}
$userId = (int) $auth['user_id'];
$table = $userType; // whitelisted above, safe to interpolate

// Raw row exactly as stored in the DB (images are still data URIs here).
function fetch_raw_row($conn, $table, $userId) {
    $stmt = $conn->prepare("SELECT * FROM `$table` WHERE id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Row as sent to the app: no password, no giant base64 strings, image URLs instead.
function build_profile($table, $userId, $row) {
    if (!$row) return null;
    unset($row['password']);
    unset($row['household_key']); // internal, never sent to the app

    $picUrl = media_url($table, 'profile_pic', $userId, $row['profile_pic'] ?? null);
    $row['profile_pic']     = $picUrl;
    $row['profile_pic_url'] = $picUrl;

    if ($table === 'driver') {
        $row['license_photo_url'] = media_url($table, 'license_photo', $userId, $row['license_photo'] ?? null);
        unset($row['license_photo']);
    }
    return $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $row = build_profile($table, $userId, fetch_raw_row($conn, $table, $userId));
    if (!$row) json_error('Account not found.', 404);
    json_ok(['user' => $row]);

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $body = get_json_body();

    $current = fetch_raw_row($conn, $table, $userId);
    if (!$current) json_error('Account not found.', 404);

    $firstName = array_key_exists('first_name', $body) ? trim($body['first_name']) : $current['first_name'];
    $lastName  = array_key_exists('last_name', $body) ? trim($body['last_name']) : $current['last_name'];
    $email     = array_key_exists('email', $body) ? trim($body['email']) : ($current['email'] ?? '');
    $phone     = array_key_exists('phone', $body) ? trim($body['phone']) : ($current['phone'] ?? '');

    // Middle name and name extension are optional; empty means "clear it".
    $middleName = array_key_exists('middle_name', $body)
        ? trim((string) $body['middle_name'])
        : trim((string) ($current['middle_name'] ?? ''));
    $nameExtension = array_key_exists('name_extension', $body)
        ? trim((string) $body['name_extension'])
        : trim((string) ($current['name_extension'] ?? ''));

    if ($firstName === '' || $lastName === '') {
        json_error('First name and last name are required.');
    }
    if (mb_strlen($middleName) > 100) {
        json_error('Middle name must be 100 characters or less.');
    }
    if (mb_strlen($nameExtension) > 10) {
        json_error('Name extension must be 10 characters or less.');
    }
    $middleName    = $middleName !== '' ? $middleName : null;
    $nameExtension = $nameExtension !== '' ? $nameExtension : null;

    if ($email === '' && $phone === '') {
        json_error('Either email or phone is required.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_error('Please enter a valid email address.');
    }

    // Prevent silently colliding with another account's login identifier.
    // Email is compared with BINARY (case-sensitive); phone is compared normally.
    if ($email !== '' || $phone !== '') {
        $stmt = $conn->prepare(
            "SELECT id FROM `$table` WHERE id != ? AND ((email != '' AND BINARY email = ?) OR (phone != '' AND phone = ?)) LIMIT 1"
        );
        $stmt->bind_param('iss', $userId, $email, $phone);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            json_error('That email or phone is already used by another account.', 409);
        }
    }

    // Province / municipality: editable, but BiMAP only covers Malita, Davao Occidental.
    $province     = array_key_exists('province', $body) ? trim($body['province']) : ($current['province'] ?? 'Davao Occidental');
    $municipality = array_key_exists('municipality', $body) ? trim($body['municipality']) : ($current['municipality'] ?? 'Malita');
    if (strcasecmp($province, 'Davao Occidental') !== 0) {
        json_error('BiMAP only covers Davao Occidental.');
    }
    if (strcasecmp($municipality, 'Malita') !== 0) {
        json_error('BiMAP only covers Malita.');
    }
    $province     = 'Davao Occidental';
    $municipality = 'Malita';

    $addressSent = array_key_exists('barangay', $body) || array_key_exists('household_address', $body);
    $newBarangay = array_key_exists('barangay', $body) ? trim($body['barangay']) : ($current['barangay'] ?? '');
    $newAddress  = array_key_exists('household_address', $body)
        ? trim($body['household_address'])
        : ($current['household_address'] ?? '');

    // Resident: barangay + household address (one account per household).
    if ($table === 'resident' && $addressSent) {
        $err = apply_resident_address_update($conn, $userId, $newBarangay, $newAddress);
        if ($err !== null) {
            json_error($err, 409);
        }
    }

    // Driver: barangay + address are editable; location text is rebuilt from them.
    $driverBarangay = $current['barangay'] ?? null;
    $driverAddress  = $current['household_address'] ?? null;
    $location       = $current['location'] ?? '';
    if ($table === 'driver' && $addressSent) {
        $canon = canonical_barangay($newBarangay);
        if ($canon === null) {
            json_error('Please select a barangay in Malita, Davao Occidental.');
        }
        if (mb_strlen($newAddress) < 3 || mb_strlen($newAddress) > 200) {
            json_error('Address / landmark must be between 3 and 200 characters.');
        }
        $driverBarangay = $canon;
        $driverAddress  = $newAddress;
        $location = $newAddress . ', Brgy. ' . $canon . ', ' . $municipality . ', ' . $province;
        if (mb_strlen($location) > 200) {
            $location = mb_substr($location, 0, 200);
        }
    }

    // Driver: license number and photo can be edited directly.
    $licenseNumberSent = false;
    $newLicenseNumber  = '';
    $newLicenseData    = null;   // data URI, stored in the database
    if ($table === 'driver') {
        if (array_key_exists('license_number', $body)) {
            $newLicenseNumber = trim($body['license_number']);
            if ($newLicenseNumber === '') {
                json_error("Driver's license number is required.");
            }
            if (mb_strlen($newLicenseNumber) > 50) {
                json_error('License number is too long.');
            }
            $licenseNumberSent = true;
        }
        $licB64 = (string) ($body['license_photo_base64'] ?? '');
        if ($licB64 !== '') {
            $newLicenseData = image_to_data_uri($licB64, ['image/jpeg', 'image/png']);
            if ($newLicenseData === null) {
                json_error('License photo must be a JPG or PNG under 5MB.');
            }
        }
    }

    // Profile picture (kept in the database as a data URI).
    $profilePic = $current['profile_pic'] ?? null;   // raw stored value
    if (array_key_exists('profile_pic_base64', $body) && $body['profile_pic_base64']) {
        $newPic = image_to_data_uri($body['profile_pic_base64'], ['image/jpeg', 'image/png', 'image/webp']);
        if ($newPic === null) {
            json_error('Profile photo must be a JPG, PNG or WEBP under 5MB.');
        }
        delete_legacy_image($profilePic);   // old on-disk file, if any
        $profilePic = $newPic;
    }

    if ($table === 'driver') {
        $stmt = $conn->prepare(
            "UPDATE `driver` SET first_name = ?, middle_name = ?, last_name = ?, name_extension = ?, email = ?, phone = ?, province = ?, municipality = ?, barangay = ?, household_address = ?, location = ?, profile_pic = ? WHERE id = ?"
        );
        $stmt->bind_param('ssssssssssssi', $firstName, $middleName, $lastName, $nameExtension, $email, $phone, $province, $municipality, $driverBarangay, $driverAddress, $location, $profilePic, $userId);
    } else {
        $stmt = $conn->prepare(
            "UPDATE `resident` SET first_name = ?, middle_name = ?, last_name = ?, name_extension = ?, email = ?, phone = ?, province = ?, municipality = ?, profile_pic = ? WHERE id = ?"
        );
        $stmt->bind_param('sssssssssi', $firstName, $middleName, $lastName, $nameExtension, $email, $phone, $province, $municipality, $profilePic, $userId);
    }
    $stmt->execute();

    // Driver license changes (saved separately from the basic profile fields).
    if ($table === 'driver' && $licenseNumberSent) {
        $u = $conn->prepare("UPDATE `driver` SET license_number = ?, driver_license = ? WHERE id = ?");
        $u->bind_param('ssi', $newLicenseNumber, $newLicenseNumber, $userId);
        $u->execute();
    }
    if ($table === 'driver' && $newLicenseData !== null) {
        $oldPhoto = (string) ($current['license_photo'] ?? '');

        $u = $conn->prepare("UPDATE `driver` SET license_photo = ? WHERE id = ?");
        $u->bind_param('si', $newLicenseData, $userId);
        $u->execute();

        delete_legacy_image($oldPhoto);   // old on-disk file, if any
    }

    $row = build_profile($table, $userId, fetch_raw_row($conn, $table, $userId));
    json_ok(['user' => $row]);

} else {
    json_error('Method not allowed. Use GET or POST.', 405);
}
