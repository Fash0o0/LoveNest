<?php
declare(strict_types=1);

require_once __DIR__ . '/couple/content.php';
require __DIR__ . '/admin/connect.php';

$path = $_GET['path'] ?? null;
$photo = is_string($path) && coupleValidPhotoPath($path) && coupleReady($connect) ? coupleMediaRow($connect, $path) : null;
$allowed = $photo && $photo['state'] === 'public';
if ($photo && $photo['state'] === 'pending') {
    coupleSession();
    $allowed = (coupleMember($connect) && hash_equals($photo['uploader'], coupleUploadActor(false))) ||
        (coupleAdmin($connect) && hash_equals($photo['uploader'], coupleUploadActor(true)));
    session_write_close();
}
$file = $allowed ? coupleImageFile($path) : null;
$type = $file ? coupleImageType($file) : null;
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if (!$type || !($handle = @fopen($file, 'rb'))) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $type);
fpassthru($handle);
fclose($handle);

