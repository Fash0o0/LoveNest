<?php
require_once dirname(__DIR__) . '/couple/content.php';
function albumFailure($message, $status = 400)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('error' => $message), JSON_UNESCAPED_UNICODE);
    exit;
}

function albumAuthorizeRequest(bool $admin = true): mysqli
{
    coupleSession();
    require __DIR__ . '/connect.php';
    try {
        coupleCheckPost();
        coupleRequireReady($connect);
        coupleContentPermission($connect, 'lovelist', [], $admin);
    } catch (Throwable $error) {
        [$status, $message] = coupleError($error);
        albumFailure($message, $status);
    }
    return $connect;
}

function albumMetadata()
{
    $date = isset($_POST['imgDatd']) && is_string($_POST['imgDatd']) ? trim($_POST['imgDatd']) : '';
    $description = isset($_POST['imgText']) && is_string($_POST['imgText']) ? trim($_POST['imgText']) : '';
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) {
        albumFailure('请选择有效日期。');
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < '1900-01-01') {
        albumFailure('请选择有效日期。');
    }
    if ($description === '' || !preg_match('//u', $description) ||
        preg_match_all('/./us', $description) > 25 || preg_match('/[\x00-\x1f\x7f]/u', $description)) {
        albumFailure('请填写1至25个字符的图片描述。');
    }
    return array($date, $description);
}
