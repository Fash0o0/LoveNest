<?php
require_once __DIR__ . '/albumUploadCommon.php';
$connect = albumAuthorizeRequest();
try {
    coupleAlbumSave($connect, 0);
    header('Content-Type: text/plain; charset=utf-8');
    echo '1';
} catch (Throwable $error) {
    [$status, $message] = coupleError($error);
    albumFailure($message, $status);
}
