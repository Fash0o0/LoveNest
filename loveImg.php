<?php
require_once __DIR__ . '/couple/media.php';
include_once 'head.php';

$ready = coupleReady($connect);
$photos = $ready
    ? $connect->query("SELECT path, description, created_at FROM couple_photos WHERE state = 'public' ORDER BY created_at DESC, path")->fetch_all(MYSQLI_ASSOC)
    : $connect->query('SELECT imgUrl, imgText, imgDatd FROM loveImg ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC);
$albumDetails = [];
$hosts = couplePhotoHosts();
if ($ready) {
    foreach ($connect->query('SELECT imgUrl, imgText, imgDatd FROM loveImg ORDER BY id DESC') as $entry) {
        $path = couplePhotoPaths([$entry['imgUrl']], $hosts)[0] ?? null;
        if ($path !== null) $albumDetails[$path] ??= $entry;
    }
}

// Legacy records can reference the same upload using a relative or absolute URL.
$photoKey = static fn(string $url): string => couplePhotoPath($url, $hosts) ?? $url;
$gallery = [];
foreach ($photos as $photo) {
    $url = $ready ? couplePhotoUrl($photo['path']) : little_safe_url($photo['imgUrl']);
    if ($url === '') continue;
    $details = $ready ? ($albumDetails[$photo['path']] ?? []) : $photo;
    $key = $ready ? $photo['path'] : $photoKey($url);
    $path = $ready ? $photo['path'] : (parse_url($url, PHP_URL_PATH) ?: '');
    $name = pathinfo(rawurldecode($path), PATHINFO_FILENAME);
    $gallery[$key] ??= [
        'url' => $url,
        'caption' => trim(html_entity_decode((string) ($details['imgText'] ?? $photo['description'] ?? ''), ENT_QUOTES, 'UTF-8')),
        'date' => (string) ($details['imgDatd'] ?? ''),
        'indexed' => (string) ($photo['created_at'] ?? ''),
        'path' => $path,
        'name' => str_starts_with($name, 'ln-managed-') ? '' : $name,
    ];
}

$moments = [];
if ($gallery) {
    foreach ($connect->query('SELECT * FROM article ORDER BY articletime DESC, id DESC') as $row) {
        $keys = array_map($photoKey, array_filter(couplePhotoUrls('article', $row), 'is_string'));
        $matches = array_intersect_key(array_fill_keys($keys, true), $gallery);
        if (!$matches) continue;
        $moment = little_record($row, $text);
        foreach (array_keys($matches) as $key) $moments[$key] ??= $moment;
    }
}
$day = static fn(string $date): string => preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ]|$)/', $date, $parts)
    && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? substr($date, 0, 10) : '';
$years = [];
foreach ($gallery as $key => &$photo) {
    $moment = $moments[$key] ?? [];
    $momentDate = $day($moment['iso'] ?? '');
    $photo['date'] = $day($photo['date']) ?: $momentDate;
    if ($photo['date'] === '') {
        // Scanned photos use file mtime in the index, which may be the date of a backup restore.
        if ($photo['name'] !== '' && preg_match('~^(?:/?images/)?(\d{4})/(0[1-9]|1[0-2])/~', $photo['path'], $parts)) {
            $photo['date'] = $parts[1] . '-' . $parts[2];
        } else {
            $photo['date'] = $day($photo['indexed']);
        }
    }
    $photo['year'] = substr($photo['date'], 0, 4);
    $photo['momentDate'] = $momentDate ?: $photo['date'];
    $photo['title'] = $moment['title'] ?? '';
    $photo['description'] = $photo['caption'] !== '' ? $photo['caption'] : ($moment['excerpt'] ?? '');
    $photo['caption'] = $photo['title'] ?: ($photo['caption'] ?: ($photo['name'] ?: '相册照片'));
    if ($photo['year'] !== '') $years[$photo['year']] = true;
}
unset($photo);
usort($gallery, static fn(array $a, array $b): int => strcmp($b['date'], $a['date']));
krsort($years, SORT_NUMERIC);
?>
<head><meta charset="utf-8"><title><?= little_escape((string) $text['title']) ?> — 恋爱相册</title></head>
<body>
<div id="pjax-container">
    <main class="album">
        <h1>恋爱相册</h1>
        <div class="album__years" role="group" aria-label="按年份筛选">
            <button type="button" class="soft-feedback" data-album-year="" aria-pressed="true" aria-controls="album-photos">全部</button>
            <?php foreach (array_keys($years) as $year): ?>
                <button type="button" class="soft-feedback" data-album-year="<?= $year ?>" aria-pressed="false" aria-controls="album-photos"><?= $year ?> 年</button>
            <?php endforeach; ?>
        </div>
        <?php if (!$gallery): ?><p class="album__empty">相册里还没有照片。</p><?php endif; ?>
        <div class="album__photos" id="album-photos">
            <?php foreach ($gallery as $photo):
                $layoutSeed = hexdec(substr(hash('sha256', $photo['url']), 0, 6));
                $tilt = ($layoutSeed % 13 - 6) / 2;
                $offset = intdiv($layoutSeed, 13) % 9;
                $tape = ['', '', 'blue', 'pink', 'blue'][intdiv($layoutSeed, 117) % 5];
                ?>
                <figure class="album__card soft-lift-card" data-photo-year="<?= little_escape($photo['year']) ?>"
                        style="--photo-tilt: <?= $tilt ?>deg; --photo-offset: <?= $offset ?>px;"
                        <?php if ($tape !== ''): ?>data-tape="<?= $tape ?>"<?php endif; ?>>
                    <a href="<?= little_escape($photo['url']) ?>" data-no-pjax data-view-photo
                       data-title="<?= little_escape($photo['title'] ?: $photo['caption']) ?>"
                       data-date="<?= little_escape($photo['momentDate']) ?>"
                       data-description="<?= little_escape($photo['description']) ?>">
                        <img src="<?= little_escape($photo['url']) ?>" alt="<?= little_escape($photo['caption']) ?>" loading="lazy" decoding="async">
                    </a>
                    <figcaption>
                        <span><?= little_escape($photo['caption']) ?></span>
                        <?php if ($photo['date']): ?><time datetime="<?= little_escape($photo['date']) ?>"><?= little_escape($photo['date']) ?></time><?php endif; ?>
                    </figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php include_once 'footer.php'; ?>
</body></html>
