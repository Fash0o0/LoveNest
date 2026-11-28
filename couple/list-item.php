<?php
$status = ((string) $list['icon'] === '1') ? 'completed' : 'pending';
$completed = $status === 'completed';
$id = (int) $list['id'];
$eventName = htmlspecialchars((string) $list['eventname'], ENT_QUOTES, 'UTF-8', false);
$imageUrl = little_safe_url((string) ($list['imgurl'] ?? ''));
$hasImage = $imageUrl !== '';
$attachmentId = 'list-attachment-' . $id;
$statusLabel = $completed ? '标为未完成' : '标为完成';
ob_start();
?>
<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    <?php if ($completed): ?>
        <path d="m6 12 4 4 8-8"/>
    <?php else: ?>
        <circle cx="12" cy="12" r="7"/>
    <?php endif; ?>
</svg>
<?php $statusIcon = ob_get_clean(); ?>
<li class="list-item" id="item-<?= $id ?>" data-list-item data-status="<?= $status ?>">
    <div class="list-item__row">
    <?php if ($member): ?>
        <form class="list-item__toggle" data-entry-status method="post" action="/couple-edit.php?kind=list&amp;id=<?= $id ?>">
            <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="icon" value="<?= $completed ? '0' : '1' ?>">
            <button type="submit" aria-label="<?= $statusLabel ?>" title="<?= $statusLabel ?>">
                <span class="list-item__status list-item__status--<?= $status ?>"><?= $statusIcon ?></span>
            </button>
        </form>
    <?php else: ?>
        <span class="list-item__status list-item__status--<?= $status ?>" role="img"
            aria-label="<?= $completed ? '已完成' : '未完成' ?>"><?= $statusIcon ?></span>
    <?php endif; ?>
    <?php if ($hasImage): ?>
    <button type="button" class="list-item__summary" data-list-expand
        aria-label="展开“<?php echo $eventName; ?>”的附件"
        aria-expanded="false" aria-controls="<?php echo $attachmentId; ?>">
    <?php else: ?>
    <div class="list-item__summary">
    <?php endif; ?>
        <span class="list-item__title"><?php echo $eventName; ?></span>
        <?php if ($hasImage): ?>
            <svg class="list-item__photo-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect x="3" y="4" width="18" height="16" rx="3"/><path d="m3 16 5-5 4 4 3-3 6 6"/><circle cx="16" cy="9" r="1"/>
            </svg>
        <?php endif; ?>
        <?php if ($hasImage): ?>
    </button>
        <?php else: ?>
    </div>
        <?php endif; ?>
    <?php if ($member): ?>
        <?php coupleItemMenu('list', $id, '事项操作'); ?>
    <?php endif; ?>
    </div>
    <?php if ($hasImage): ?>
    <div class="list-item__attachment" id="<?php echo $attachmentId; ?>" hidden>
        <div class="list-item__attachment-content">
        <a href="<?= little_escape($imageUrl) ?>" data-no-pjax data-view-photo
           data-title="<?= $eventName ?>">
            <img data-list-image="<?= little_escape($imageUrl) ?>"
                 alt="<?= $eventName ?>" loading="lazy" decoding="async">
        </a>
        </div>
    </div>
    <?php endif; ?>
</li>
