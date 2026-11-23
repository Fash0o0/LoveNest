<?php
declare(strict_types=1);

require_once __DIR__ . '/couple/content.php';
coupleSession();
require __DIR__ . '/admin/connect.php';
header('Cache-Control: private, no-store');

$admin = ($_GET['scope'] ?? '') === 'admin';
$json = !$admin && ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
$target = match ($_GET['kind'] ?? '') {
    'moment' => ['article', 'articletitle', '点滴', $admin ? '/admin/littleSet.php' : '/little.php'],
    'list' => ['lovelist', 'eventname', '共享清单事项', $admin ? '/admin/lovelist.php' : '/list.php'],
    'album' => $admin ? ['loveImg', 'imgText', '相册条目', '/admin/loveImgSet.php'] : null,
    default => null,
};
try {
    if (!$target) {
        throw new InvalidArgumentException('删除对象无效。');
    }
    [$kind, $titleField, $label, $back] = $target;
    $id = coupleId($_GET['id'] ?? null);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        coupleCheckPost();
        $signature = is_string($_POST['signature'] ?? null) ? $_POST['signature'] : '';
        $failed = coupleDeleteContent($connect, $kind, $id, $admin, $signature);
        $notice = $failed ? '内容已删除。有照片等待管理员重试清理。' : '内容已删除。';
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['id' => $id, 'message' => $notice]);
            exit;
        }
        $_SESSION['couple_notice'] = $notice;
        header('Location: ' . $back, true, 303);
        exit;
    }
} catch (Throwable $error) {
    [$status, $message] = coupleError($error);
    http_response_code($status);
}
if (isset($id) && (!isset($status) || $status === 409)) {
    try {
        [$record, $photos, $signature] = coupleDeletePreview($connect, $kind, $id, $admin);
    } catch (Throwable $error) {
        [$status, $message] = coupleError($error);
        http_response_code($status);
    }
}
if ($json) {
    header('Content-Type: application/json; charset=utf-8');
    $preview = isset($record) ? [
        'title' => html_entity_decode((string) $record[$titleField], ENT_QUOTES, 'UTF-8'),
        'photos' => $photos, 'signature' => $signature, 'csrf' => coupleToken()
    ] : [];
    if (isset($message)) $preview['error'] = $message;
    echo json_encode($preview, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
include __DIR__ . '/head.php';
?>
<title>确认删除</title>
<body>
<main id="pjax-container">
    <section class="couple-panel">
        <a data-no-pjax href="<?= $back ?? '/little.php' ?>">← 返回</a>
        <h1>确认删除<?= $label ?? '' ?></h1>
        <?php if (isset($message)): ?><p class="couple-notice" role="alert"><?= little_escape($message) ?></p><?php endif; ?>
        <?php if (isset($record)): ?>
            <p><strong><?= little_escape(html_entity_decode((string) $record[$titleField], ENT_QUOTES, 'UTF-8')) ?></strong></p>
            <p><?= $kind === 'lovelist' ? '双方共享的这条事项将被删除。' : '删除后无法在站点恢复这条记录。' ?></p>
            <?php foreach (['delete' => '将从相册和服务器删除', 'keep' => '其他记录仍在使用，将保留'] as $key => $caption): ?>
                <?php if ($photos[$key]): ?>
                    <h2><?= $caption ?></h2>
                    <ul><?php foreach ($photos[$key] as $path): ?>
                        <li><a target="_blank" rel="noopener" href="<?= little_escape(couplePhotoUrl($path)) ?>"><?= little_escape($path) ?></a></li>
                    <?php endforeach; ?></ul>
                <?php endif; ?>
            <?php endforeach; ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
                <input type="hidden" name="signature" value="<?= little_escape($signature) ?>">
                <button class="couple-button couple-danger" type="submit">确认删除</button>
            </form>
        <?php endif; ?>
    </section>
</main>
<?php include __DIR__ . '/footer.php'; ?>
</body></html>
