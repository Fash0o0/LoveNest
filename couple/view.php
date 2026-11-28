<?php
declare(strict_types=1);

require_once __DIR__ . '/media.php';

function coupleReturnPage(mixed $value): string
{
    $fallback = '/little.php';
    if (!is_string($value) || strlen($value) > 1500 || !str_starts_with($value, '/') || str_starts_with($value, '//')) {
        return $fallback;
    }
    $parts = parse_url($value);
    $page = $parts['path'] ?? '';
    if (!in_array($page, ['/', '/index.php', '/about.php', '/leaving.php', '/little.php', '/loveImg.php', '/list.php', '/page.php', '/weather.php'], true)) {
        return $fallback;
    }
    parse_str($parts['query'] ?? '', $query);
    if ($page === '/page.php') {
        $id = filter_var($query['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) return $fallback;
        $page .= '?id=' . $id;
    } elseif ($page === '/weather.php' && in_array($query['person'] ?? null, ['boy', 'girl'], true)) {
        $page .= '?person=' . $query['person'];
    }
    $anchor = $parts['fragment'] ?? '';
    return $page . (preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $anchor) ? '#' . $anchor : '');
}

function coupleAccountControl(int $member, array $settings, string $return): void
{
    if (!$member) {
        ?>
        <a class="account-login glass-control soft-lift-button" data-glass data-no-pjax data-account-login href="/couple-login.php?return=<?= rawurlencode($return) ?>" aria-label="情侣登录">登录</a>
        <?php
        return;
    }
    $field = $member === 1 ? 'boy' : 'girl';
    $name = html_entity_decode((string) ($settings[$field] ?: ($member === 1 ? '男方' : '女方')), ENT_QUOTES, 'UTF-8');
    $qq = (string) ($settings[$field . 'img'] ?? '');
    ?>
    <details class="account-menu">
        <summary aria-label="<?= little_escape($name) ?>的账号">
            <span class="account-avatar" aria-hidden="true">
                <?= little_escape(preg_match('/^./us', $name, $first) ? $first[0] : '我') ?>
                <?php if (ctype_digit($qq)): ?><img src="https://q1.qlogo.cn/g?b=qq&amp;nk=<?= $qq ?>&amp;s=100" alt="" onerror="this.hidden=true"><?php endif; ?>
            </span>
        </summary>
        <div class="account-popover" data-glass>
            <strong><?= little_escape($name) ?></strong>
            <form action="/couple-login.php" method="post" data-account-logout>
                <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="return" value="<?= little_escape($return) ?>">
                <button type="submit">退出登录</button>
            </form>
        </div>
    </details>
    <?php
}

function coupleItemMenu(string $kind, int $id, string $label): void
{
    ?>
    <details class="list-item__actions" data-list-menu name="<?= $kind ?>-actions">
        <summary class="list-icon-button" aria-label="<?= little_escape($label) ?>" title="更多操作">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/></svg>
        </summary>
        <div class="list-item__menu" data-glass>
            <button type="button" data-editor="/couple-edit.php?kind=<?= $kind ?>&amp;id=<?= $id ?>" aria-label="编辑" title="编辑">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 5 4 4M4 20l4.5-1 11-11a2.8 2.8 0 0 0-4-4l-11 11L4 20Z"/></svg>
            </button>
            <button type="button" data-delete="/couple-delete.php?kind=<?= $kind ?>&amp;id=<?= $id ?>" aria-label="删除" title="删除">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"/></svg>
            </button>
        </div>
    </details>
    <?php
}

function coupleNotice(): void
{
    $notice = $_SESSION['couple_notice'] ?? '';
    unset($_SESSION['couple_notice']);
    if ($notice !== '') echo '<p class="couple-notice" role="status">' . little_escape($notice) . '</p>';
}
