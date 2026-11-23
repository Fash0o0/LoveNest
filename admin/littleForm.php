<?php
require_once dirname(__DIR__) . '/little-service.php';
require_once dirname(__DIR__) . '/couple/bootstrap.php';
$memberId = $memberId ?? 0;
if (empty($_SESSION['album_csrf'])) $_SESSION['album_csrf'] = bin2hex(random_bytes(32));
$editing = !empty($momentRow);
$row = $editing ? $momentRow : ['id'=>0, 'articletitle'=>'', 'articletext'=>'', 'articlename'=>$text['boy'], 'articletime'=>(new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s'), 'articleimages'=>'[]'];
$record = little_record($row, $text);
$plainBody = $editing ? little_parts((string) $row['articletext'])['body'] : '';
$formDate = str_replace(' ', 'T', substr((string) $row['articletime'], 0, 16));
if (strlen($formDate) === 10) $formDate .= 'T00:00';
?>
<link href="/admin/editormd/css/editormd.css" rel="stylesheet">
<link href="/admin/assets/css/little-editor.css?v=1" rel="stylesheet">
<div class="row"><div class="col-lg-12"><div class="card"><div class="card-body">
    <?php if (empty($embedded)): ?><h4 class="header-title mb-3 size_18"><?= $editing ? '编辑点滴' : '发布点滴' ?></h4><?php endif; ?>
    <form class="couple-form" data-member="<?= $memberId ? 1 : 0 ?>" data-return="<?= $memberId ? '/little.php' : '/admin/littleSet.php' ?>" id="little-editor-form" action="<?= $memberId ? '/couple-edit.php?kind=moment' . ($editing ? '&amp;id=' . (int) $row['id'] : '') : ($editing ? 'littleupda.php' : 'littleAddPost.php') ?>" method="post">
        <input type="hidden" name="csrf" value="<?= little_escape($_SESSION['album_csrf']) ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><?php endif; ?>
        <div class="form-row">
            <?php if (!$memberId): ?>
                <?php $owner = $editing ? (int) ($row['couple_owner'] ?? 0) : 1; ?>
                <input type="hidden" name="articlename" value="<?= little_escape($record['author']) ?>">
                <label for="moment-owner">账号归属</label>
                <select class="form-control" name="couple_owner" id="moment-owner">
                    <option value="0" <?= $owner === 0 ? 'selected' : '' ?>>管理员维护（保留署名）</option>
                    <?php foreach ([1 => 'boy', 2 => 'girl'] as $id => $person): ?>
                        <option value="<?= $id ?>" <?= $owner === $id ? 'selected' : '' ?>><?= little_escape(html_entity_decode((string) $text[$person], ENT_QUOTES, 'UTF-8')) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <div class="form-group col-sm-5"><label for="moment-date">记录日期</label><input class="form-control" type="datetime-local" id="moment-date" name="articletime" value="<?= little_escape($formDate) ?>" required></div>
        </div>
        <div class="form-group"><label for="moment-title">标题</label><input class="form-control" id="moment-title" name="articletitle" value="<?= little_escape($record['title']) ?>" maxlength="100" required placeholder="为这一天写个标题"></div>
        <label for="moment-body">正文</label><p class="text-muted">记录当时的心情。照片请通过下方按钮单独上传。</p>
        <div id="test-editor"><textarea id="moment-body" name="articletext" rows="12"><?= little_escape($plainBody) ?></textarea></div>
        <fieldset class="moment-photos photo-picker"><legend>回忆照片 <small>（可选）</small></legend>
            <input type="hidden" name="articleimages" id="moment-images" value="<?= little_escape(json_encode($record['images'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
            <input id="moment-files" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden>
            <?php
            require_once __DIR__ . '/photoPicker.php';
            photoPickerTrigger('moment-choose', '添加回忆照片', '可一次选择多张，也可继续追加');
            ?>
            <span id="moment-image-count" class="ml-2 text-muted"></span>
            <div id="moment-photo-list" class="moment-photo-list" aria-label="点滴照片列表"></div>
        </fieldset>
        <div id="moment-status" role="status" aria-live="polite" class="my-3"></div>
        <progress id="moment-progress" max="100" value="0" class="w-100 mb-3" aria-label="照片上传进度" hidden></progress>
        <div class="text_right"><button class="btn btn-primary" type="submit" id="moment-save"><?= $editing ? '保存修改' : '发布点滴' ?></button></div>
    </form>
</div></div></div></div>
<script src="/admin/editormd/editormd.js"></script>
<script>
$(function () {
    if (!window.editormd) return;
    const panel = document.documentElement.hasAttribute('data-couple-editor');
    const save = document.getElementById('moment-save');
    if (panel) save.disabled = true;
    window.littleEditor = editormd('test-editor', {
        height: panel ? 245 : 380,
        watch: !panel,
        onload: function () {
            if (panel && save.form.getAttribute('aria-busy') !== 'true') save.disabled = false;
        },
        htmlDecode: true, saveHTMLToTextarea: true, path: '/admin/editormd/lib/',
        toolbarIcons: function () { return ['undo','redo','|','bold','italic','del','quote','|','h1','h2','h3','|','list-ul','list-ol','hr','link','|','preview','watch','fullscreen']; }
    });
});
</script>
<script src="/admin/assets/js/little-editor.js?v=<?= filemtime(__DIR__ . '/assets/js/little-editor.js') ?>" defer></script>
