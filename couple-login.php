<?php
declare(strict_types=1);

require_once __DIR__ . '/couple/view.php';
coupleSession();
require __DIR__ . '/admin/connect.php';
header('Cache-Control: private, no-store');
$errorMessage = '';
$return = coupleReturnPage($_POST['return'] ?? $_GET['return'] ?? '/little.php');
$ready = coupleReady($connect);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        coupleCheckPost();
        if (($_POST['action'] ?? '') === 'logout') {
            unset($_SESSION['couple_member'], $_SESSION['couple_upload_nonce']);
            session_regenerate_id(true);
            header('Location: ' . $return, true, 303);
            exit;
        }
        if (!$ready) {
            throw new DomainException('情侣账号暂未开通。', 503);
        }
        $name = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $account = strlen($name) <= 64 && preg_match('/^[a-z0-9_.-]+$/iD', $name)
            ? $connect->execute_query('SELECT id, password_hash, session_key FROM couple_accounts WHERE username = ?', [$name])->fetch_assoc()
            : null;
        $window = time() - 600;
        $attempts = array_values(array_filter($_SESSION['couple_attempts'] ?? [], static fn (int $time): bool => $time > $window));
        if (count($attempts) >= 5) {
            throw new DomainException('登录尝试次数过多，请十分钟后再试。', 429);
        }
        $attempts[] = time();
        $_SESSION['couple_attempts'] = $attempts;
        $hash = $account['password_hash'] ?? '$2y$12$H0sApCKSXLV/ZmPhjUY2aexLoX3x3Rl/y8rRbXm/bZLi4iB6dVXC2';
        if (strlen($password) > 72 || !password_verify($password, $hash) || !$account) {
            throw new DomainException('账号或密码错误。', 401);
        }
        session_regenerate_id(true);
        unset($_SESSION['couple_attempts'], $_SESSION['couple_upload_nonce'], $_SESSION['album_csrf']);
        $_SESSION['couple_member'] = [(int) $account['id'], $account['session_key']];
        header('Location: ' . $return, true, 303);
        exit;
    } catch (Throwable $error) {
        [$status, $errorMessage] = coupleError($error);
        http_response_code($status);
    }
}
$member = coupleMember($connect);
$settings = $connect->query('SELECT logo, bgimg, boy, girl, boyimg, girlimg FROM text LIMIT 1')->fetch_assoc() ?: [];
$brand = trim(html_entity_decode((string) ($settings['logo'] ?? ''), ENT_QUOTES, 'UTF-8')) ?: 'LoveNest';
$cover = little_safe_url((string) ($settings['bgimg'] ?? '')) ?: '/Style/img/Cover.webp';
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>登录小窝 · <?= little_escape($brand) ?></title>
    <link rel="icon" href="/Style/img/like.svg">
    <link rel="stylesheet" href="/Style/css/login.css?v=<?= filemtime(__DIR__ . '/Style/css/login.css') ?>">
    <link rel="stylesheet" href="/Style/css/motion.css?v=<?= filemtime(__DIR__ . '/Style/css/motion.css') ?>">
</head>
<body>
<header class="mast">
    <a class="brand" href="/index.php"><img src="/Style/img/like.svg" alt=""><?= little_escape($brand) ?></a>
    <a class="back" href="<?= little_escape($return) ?>"><span aria-hidden="true">←</span> 返回浏览</a>
</header>
<main class="spread">
    <div class="picture"><img src="<?= little_escape($cover) ?>" alt="" onerror="this.onerror=null;this.src='/Style/img/Cover.webp'"></div>
    <section class="entry">
        <div class="form-wrap">
            <h1><?= $member ? '我的账号' : '登录小窝' ?></h1>
            <?php if ($errorMessage): ?><p class="alert" role="alert"><?= little_escape($errorMessage) ?></p><?php endif; ?>
            <?php if ($member): ?>
                <p><?= little_escape(html_entity_decode((string) $settings[$member === 1 ? 'boy' : 'girl'], ENT_QUOTES, 'UTF-8')) ?>，你已登录。</p>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
                    <input type="hidden" name="return" value="<?= little_escape($return) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button>退出登录</button>
                </form>
            <?php elseif ($ready): ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= little_escape(coupleToken()) ?>">
                    <input type="hidden" name="return" value="<?= little_escape($return) ?>">
                    <label for="username">账号</label>
                    <input id="username" name="username" value="<?= little_escape($name ?? '') ?>" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="64" required>
                    <label for="password">密码</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required>
                    <button type="submit">登录 <span aria-hidden="true">→</span></button>
                </form>
            <?php else: ?><p>情侣账号尚未开通。</p><?php endif; ?>
        </div>
    </section>
</main>
</body></html>
