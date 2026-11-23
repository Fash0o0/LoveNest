<?php
require_once __DIR__ . '/couple/media.php';
include_once 'head.php';

$ready = coupleReady($connect);
$photos = $ready
    ? $connect->query("SELECT path, description, created_at FROM couple_photos WHERE state = 'public' ORDER BY created_at DESC, path")->fetch_all(MYSQLI_ASSOC)
    : $connect->query('SELECT imgUrl, imgText, imgDatd FROM loveImg ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC);
$albumDetails = [];
if ($ready) {
    $hosts = couplePhotoHosts();
    foreach ($connect->query('SELECT imgUrl, imgText, imgDatd FROM loveImg ORDER BY id DESC') as $entry) {
        $path = couplePhotoPaths([$entry['imgUrl']], $hosts)[0] ?? null;
        if ($path !== null) $albumDetails[$path] ??= $entry;
    }
}
?>
<head><meta charset="utf-8"><title><?= little_escape((string) $text['title']) ?> — 恋爱相册</title></head>
<body>
<div id="pjax-container">
    <main class="central">
        <h1 class="text-ce">恋爱相册</h1>
        <?php if (!$photos): ?><p class="text-ce">相册里还没有照片。</p><?php endif; ?>
        <div class="couple-gallery">
            <?php foreach ($photos as $photo): ?>
                <?php
                $url = $ready ? couplePhotoUrl($photo['path']) : little_safe_url($photo['imgUrl']);
                $details = $ready ? ($albumDetails[$photo['path']] ?? null) : $photo;
                $description = $details ? html_entity_decode($details['imgText'], ENT_QUOTES, 'UTF-8') : ($photo['description'] ?: pathinfo($photo['path'], PATHINFO_FILENAME));
                $date = substr($details['imgDatd'] ?? $photo['created_at'], 0, 10);
                if ($url === '') continue;
                ?>
                <figure>
                    <a href="<?= little_escape($url) ?>" data-no-pjax target="_blank" rel="noopener">
                        <img src="<?= little_escape($url) ?>" alt="<?= little_escape($description) ?>" loading="lazy" decoding="async" width="360" height="360">
                    </a>
                    <figcaption><?= little_escape($description) ?> <time><?= little_escape($date) ?></time></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php include_once 'footer.php'; ?>
</body></html>
