<?php
require_once __DIR__ . '/albumUploadCommon.php';
$connect = albumAuthorizeRequest();
try {
    coupleAlbumSave($connect, coupleId($_POST['id'] ?? null));
    if (($_GET['return'] ?? '') === 'album') {
        header('Location: /admin/loveImgSet.php', true, 303);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo '1';
} catch (Throwable $error) {
    [$status, $message] = coupleError($error);
    albumFailure($message, $status);
}

