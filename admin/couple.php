<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/couple/content.php';
coupleSession();
require __DIR__ . '/connect.php';
header('Cache-Control: private, no-store');
if (!coupleAdmin($connect)) {
    header('Location: /admin/login.php', true, 303);
    exit;
}
$ready = coupleReady($connect);
$message = $_SESSION['couple_admin_notice'] ?? $_SESSION['couple_notice'] ?? '';
unset($_SESSION['couple_admin_notice'], $_SESSION['couple_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        coupleCheckPost();
        coupleRequireReady($connect);
        if (($_POST['action'] ?? '') === 'account') {
            $id = coupleId($_POST['id'] ?? null);
            if (!in_array($id, [1, 2], true)) {
                throw new InvalidArgumentException('请选择男方或女方账号。');
            }
            $name = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (!preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D', $name) ||
                ($password !== '' && (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")))) {
                throw new InvalidArgumentException('账号限字母、数字、点、下划线和连字符，密码须为 12 至 72 字节。');
            }
            coupleTransaction($connect, function () use ($connect, $id, $name, $password): void {
                $account = $connect->execute_query('SELECT username, password_hash FROM couple_accounts WHERE id = ? FOR UPDATE', [$id])->fetch_assoc();
                if (!$account || (!$account['password_hash'] && $password === '')) {
                    throw new InvalidArgumentException('首次开通请设置初始密码。');
                }
                if ($account['username'] !== $name || $password !== '') {
                    $hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : $account['password_hash'];
                    $connect->execute_query('UPDATE couple_accounts SET username = ?, password_hash = ?, session_key = ? WHERE id = ?',
                        [$name, $hash, bin2hex(random_bytes(32)), $id]);
                }
            });
            $message = '情侣账号已保存。';
        } else {
            $path = $_POST['path'] ?? null;
            $action = $_POST['action'] ?? '';
            if (!is_string($path) || !coupleValidPhotoPath($path) || !in_array($action, ['retry', 'remove'], true)) {
                throw new InvalidArgumentException('请选择有效照片。');
            }
            $failed = coupleMediaLock($connect, function () use ($connect, $path, $action): int {
                $references = coupleReferences($connect, couplePhotoHosts());
                $photo = coupleMediaRow($connect, $path);
                if (!$photo || !empty($references[$path])) {
                    throw new DomainException('照片状态已变更或仍在使用，请重新核对。', 409);
                }
                if ($action === 'remove') {
                    if (!coupleQueueRemoval($connect, [$path])) {
                        throw new DomainException('照片状态已变更，请重新核对。', 409);
                    }
                } elseif ($photo['state'] !== 'deleting') {
                    throw new DomainException('这张照片无需重试。', 409);
                }
                return coupleRemoveFiles($connect, [$path]);
            });
            $message = $failed ? '文件仍无法删除，请核对服务器目录权限后重试。' : '服务器照片已移除。';
        }
        $_SESSION['couple_admin_notice'] = $message;
        header('Location: /admin/couple.php', true, 303);
        exit;
    } catch (Throwable $error) {
        [$status, $message] = $error instanceof mysqli_sql_exception && $error->getCode() === 1062
            ? [409, '这个登录账号已被另一方使用。'] : coupleError($error);
        http_response_code($status);
    }
}
$accounts = $ready ? $connect->query('SELECT id, username FROM couple_accounts ORDER BY id')->fetch_all(MYSQLI_ASSOC) : [];
$detached = [];
if ($ready) {
    $references = coupleReferences($connect, couplePhotoHosts());
    foreach ($connect->query("SELECT path, state, failure FROM couple_photos WHERE state IN ('public','deleting') ORDER BY created_at DESC") as $photo) {
        if ($photo['state'] === 'deleting' || empty($references[$photo['path']])) {
            $detached[] = $photo;
        }
    }
}
require __DIR__ . '/Nav.php';
?>
<h1 class="h3">情侣账号与照片</h1>
<?php if ($message): ?><p class="alert alert-info" role="status"><?= little_escape($message) ?></p><?php endif; ?>
<?php if (!$ready): ?>
    <p>请先完成情侣功能的数据库迁移。</p>
<?php else: ?>
    <div class="row">
        <?php foreach ($accounts as $account): ?>
            <section class="col-md-6">
                <form class="card card-body" method="post">
                    <h2 class="h4"><?= (int) $account['id'] === 1 ? '男方账号' : '女方账号' ?></h2>
                    <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
                    <input type="hidden" name="action" value="account">
                    <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
                    <label>登录账号 <input class="form-control" name="username" autocomplete="off" value="<?= little_escape((string) $account['username']) ?>" maxlength="64" required></label>
                    <label><?= $account['username'] ? '新密码（留空保留原密码）' : '初始密码' ?>
                        <input class="form-control" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" <?= $account['username'] ? '' : 'required' ?>>
                    </label>
                    <button type="submit" class="btn btn-primary align-self-start">保存账号</button>
                </form>
            </section>
        <?php endforeach; ?>
    </div>
    <section class="card card-body">
        <h2 class="h4">照片清理</h2>
        <?php if (!$detached): ?><p>暂无待处理照片。</p><?php endif; ?>
        <?php foreach ($detached as $photo): ?>
            <form method="post" class="mb-3" onsubmit="return confirm('将永久删除此服务器文件，确定继续？')">
                <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
                <input type="hidden" name="path" value="<?= little_escape($photo['path']) ?>">
                <?php if ($photo['state'] === 'public'): ?>
                    <a href="<?= little_escape(couplePhotoUrl($photo['path'])) ?>"><?= little_escape($photo['path']) ?></a>
                    <button class="btn btn-sm btn-danger" name="action" value="remove">删除独立照片</button>
                <?php else: ?>
                    <span><?= little_escape($photo['path']) ?> · <?= little_escape($photo['failure'] ?? '待删除') ?></span>
                    <button class="btn btn-sm btn-danger" name="action" value="retry">重试删除</button>
                <?php endif; ?>
            </form>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/Footer.php'; ?>
</body></html>
