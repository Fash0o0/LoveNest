<?php
declare(strict_types=1);

require_once __DIR__ . '/couple/content.php';
require_once __DIR__ . '/admin/albumUploadCommon.php';
coupleSession();
require __DIR__ . '/admin/connect.php';
header('Cache-Control: private, no-store');
$json = ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
$embedded = ($_GET['panel'] ?? '') === '1';

try {
    $kind = match ($_GET['kind'] ?? '') {
        'moment' => 'article', 'list' => 'lovelist',
        default => throw new InvalidArgumentException('请选择点滴或清单。'),
    };
    $id = isset($_GET['id']) ? coupleId($_GET['id']) : 0;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        coupleCheckPost();
        if (($_POST['action'] ?? '') === 'status' && $kind === 'lovelist' && $id) {
            coupleListStatus($connect, $id, ($_POST['icon'] ?? '') === '1' ? 1 : 0);
            if (!$json) header('Location: /list.php#item-' . $id, true, 303);
        } else {
            if ($kind === 'article') {
                $id = coupleMomentSave($connect, $id, false);
            } else {
                $id = coupleListSave($connect, $id, false, 'imgurl');
            }
            if (!$json) {
                header('Content-Type: text/plain; charset=utf-8');
                echo '1';
            }
        }
        if ($json) {
            $member = coupleMember($connect);
            $row = coupleContentRow($connect, $kind, $id);
            ob_start();
            if ($kind === 'article') {
                require_once __DIR__ . '/little-view.php';
                $settings = $connect->query('SELECT * FROM text LIMIT 1')->fetch_assoc();
                little_card(little_record($row, $settings), coupleCanEditMoment($member, (int) $row['couple_owner']));
            } else {
                $list = $row;
                require_once __DIR__ . '/couple/view.php';
                require __DIR__ . '/couple/list-item.php';
            }
            $html = ob_get_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['id' => $id, 'html' => $html], JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
    $record = $id ? coupleContentRow($connect, $kind, $id) : [];
    coupleRequireReady($connect);
    $memberId = coupleContentPermission($connect, $kind, $record, false);
} catch (Throwable $error) {
    [$status, $message] = coupleError($error);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        albumFailure($message, $status);
    }
    if ($status === 401 && !$embedded) {
        header('Location: /couple-login.php', true, 303);
        exit;
    }
    http_response_code($status);
}

$back = ($kind ?? '') === 'lovelist' ? '/list.php' : '/little.php';
if ($embedded):
    $text = $connect->query('SELECT * FROM text LIMIT 1')->fetch_assoc();
    header("Content-Security-Policy: frame-ancestors 'self'");
?>
<!doctype html><html lang="zh-CN" data-couple-editor><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/Style/css/couple.css?v=<?= filemtime(__DIR__ . '/Style/css/couple.css') ?>">
<link rel="stylesheet" href="/Style/css/photo-picker.css?v=<?= filemtime(__DIR__ . '/Style/css/photo-picker.css') ?>">
<link rel="stylesheet" href="/Style/css/motion.css?v=<?= filemtime(__DIR__ . '/Style/css/motion.css') ?>">
<script src="/Style/jquery/jquery.min.js"></script>
<script src="/Style/js/couple-actions.js?v=<?= filemtime(__DIR__ . '/Style/js/couple-actions.js') ?>" defer></script>
<?php else: include __DIR__ . '/head.php'; endif;
?>
<title><?= $back === '/list.php' ? '编辑清单' : '点滴编辑器' ?></title>
<?php if ($embedded): ?></head><?php endif; ?>
<body>
<main id="pjax-container">
    <section class="couple-panel couple-panel--editor">
        <?php if (!$embedded): ?><a data-no-pjax href="<?= $back ?>">← 返回<?= $back === '/list.php' ? '清单' : '点滴' ?></a><?php endif; ?>
        <?php if (isset($message)): ?>
            <p class="couple-notice" role="alert"><?= little_escape($message) ?></p>
        <?php elseif ($kind === 'article'): ?>
            <?php $momentRow = $record; require __DIR__ . '/admin/littleForm.php'; ?>
        <?php else: ?>
            <?php if (!$embedded): ?><h1><?= $id ? '编辑清单事项' : '新增清单事项' ?></h1><?php endif; ?>
            <form id="list-photo-form" class="couple-form" action="/couple-edit.php?kind=list<?= $id ? '&amp;id=' . $id : '' ?>" data-member="1" data-return="/list.php" method="post">
                <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
                <label>想一起做什么？ <input name="eventname" value="<?= little_escape(html_entity_decode((string) ($record['eventname'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>" maxlength="200" placeholder="写下想一起做的事" required <?= $embedded ? 'autofocus' : '' ?>></label>
                <?php if ($id || !$embedded): ?>
                    <label class="couple-checkbox list-editor__status">
                        <input type="checkbox" name="icon" value="1" aria-label="已完成" <?= ($record['icon'] ?? 0) == 1 ? 'checked' : '' ?>>
                        <span class="list-editor__pending" aria-hidden="true">尚未完成</span><span class="list-editor__completed" aria-hidden="true">已完成</span>
                    </label>
                <?php endif; ?>
                <div class="list-editor__photo photo-picker">
                  <p class="list-editor__photo-label">回忆照片 <small>（可选）</small></p>
                    <?php
                    require_once __DIR__ . '/admin/photoPicker.php';
                    photoPickerTrigger('album-upload', '添加回忆照片', '选择一张照片上传');
                    ?>
                    <details class="entry-photo-options">
                        <summary>使用图片链接</summary>
                        <label>图片链接 <input name="imgurl" maxlength="300" value="<?= little_escape(html_entity_decode((string) ($record['imgurl'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>" placeholder="粘贴图片链接"></label>
                    </details>
                    <?php require __DIR__ . '/admin/listPhotoFields.php'; ?>
                </div>
                <p data-save-status role="status"></p>
                <div class="couple-actions">
                    <?php if ($embedded): ?><button class="couple-button list-editor__cancel" type="button" data-close-couple-panel>取消</button><?php endif; ?>
                    <button class="couple-button" type="submit" id="album-save"><?= $id ? '保存修改' : '新增事项' ?></button>
                </div>
            </form>
            <script src="/admin/assets/js/album-upload.js?v=<?= filemtime(__DIR__ . '/admin/assets/js/album-upload.js') ?>" defer></script>
        <?php endif; ?>
    </section>
</main>
<?php if (!$embedded) include __DIR__ . '/footer.php'; ?>
</body></html>
