<?php
require_once __DIR__ . '/listPhotoCommon.php';
$connect = albumAuthorizeRequest();
try {
    coupleListSave($connect, coupleId($_POST['id'] ?? null), true, 'imgurl');
    header('Content-Type: text/plain; charset=utf-8');
    echo '1';
} catch (Throwable $error) {
    [$status, $message] = coupleError($error);
    albumFailure($message, $status);
}
