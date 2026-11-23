<?php
require_once __DIR__ . '/listPhotoCommon.php';
$connect = albumAuthorizeRequest();
try {
    coupleListSave($connect, 0, true, 'img');
    header('Content-Type: text/plain; charset=utf-8');
    echo '1';
} catch (Throwable $error) {
    [$status, $message] = coupleError($error);
    albumFailure($message, $status);
}
