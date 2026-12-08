<?php
// Shared helpers for images that are stored IN THE DATABASE (data URIs)
// instead of on the server's disk (Render wipes its disk on every restart).

// Short token derived from the image itself. It goes in the URL so image
// links can't be guessed by just changing the id, and it changes whenever
// the picture changes (so apps never show a stale cached photo).
function image_token(string $value): string
{
    return substr(sha1($value), 0, 24);
}

// Validates a base64 image (with or without the "data:image/...;base64," prefix)
// and returns a clean data URI, or null if it is invalid / too big / wrong type.
function image_to_data_uri($input, array $allowedMimes, int $maxBytes = 5242880): ?string
{
    $input = trim((string) $input);
    if ($input === '') return null;

    if (preg_match('#^data:image/[a-z0-9.+-]+;base64,#i', $input)) {
        $input = substr($input, strpos($input, ',') + 1);
    }
    $input = preg_replace('/\s+/', '', $input);

    $bytes = base64_decode($input, true);
    if ($bytes === false || $bytes === '') return null;
    if (strlen($bytes) > $maxBytes) return null;

    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime, $allowedMimes, true)) return null;

    return 'data:' . $mime . ';base64,' . base64_encode($bytes);
}

// Turns whatever is stored in the DB into a URL the app / browser can load.
//   - full URL            -> returned as is
//   - data URI            -> https://host/api/media.php?...  (served by media.php)
//   - old "uploads/..."   -> old public URL, only if that file still exists
//   - anything else       -> null (the app shows its default avatar)
function media_url(string $table, string $field, int $id, $value): ?string
{
    $value = trim((string) $value);
    if ($value === '') return null;
    if (preg_match('#^https?://#i', $value)) return $value;

    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';

    if (strncmp($value, 'data:', 5) === 0) {
        return $scheme . '://' . $host . '/api/media.php?t=' . urlencode($table)
             . '&f=' . urlencode($field) . '&id=' . $id . '&k=' . image_token($value);
    }

    // Legacy file path from before this change
    $clean = ltrim(str_replace('\\', '/', $value), '/');
    if (strncmp($clean, 'uploads/', 8) === 0 && is_file(__DIR__ . '/../' . $clean)) {
        return $scheme . '://' . $host . '/' . $clean;
    }
    return null;
}

// Deletes an old on-disk image (legacy rows only). Does nothing for data URIs.
function delete_legacy_image($value): void
{
    $value = trim((string) $value);
    if ($value === '' || strncmp($value, 'data:', 5) === 0) return;
    $clean = ltrim(str_replace('\\', '/', $value), '/');
    if (strncmp($clean, 'uploads/', 8) === 0 && is_file(__DIR__ . '/../' . $clean)) {
        @unlink(__DIR__ . '/../' . $clean);
    }
}
