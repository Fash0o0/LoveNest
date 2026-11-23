<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/little-service.php';

function couplePhotoPath(string $url, array $hosts = []): ?string
{
    $parsed = parse_url(html_entity_decode(trim($url), ENT_QUOTES, 'UTF-8'));
    if ($parsed === false || isset($parsed['user']) || isset($parsed['pass'])) {
        return null;
    }
    if (isset($parsed['host']) || isset($parsed['scheme'])) {
        if (!in_array(strtolower($parsed['scheme'] ?? ''), ['http', 'https', ''], true) ||
            !in_array(strtolower($parsed['host'] ?? ''), $hosts, true)) {
            return null;
        }
    }
    $path = ltrim($parsed['path'] ?? '', '/');
    if ($path === 'photo.php') {
        parse_str($parsed['query'] ?? '', $query);
        $path = $query['path'] ?? '';
        return is_string($path) && coupleValidPhotoPath($path) ? $path : null;
    }
    if (str_starts_with($path, 'images/')) {
        $path = rawurldecode(substr($path, 7));
        return coupleValidPhotoPath($path) ? $path : null;
    }
    return null;
}

function coupleValidPhotoPath(string $path): bool
{
    return strlen($path) <= 512 && !str_starts_with($path, '/') && preg_match('//u', $path) === 1 &&
        strpbrk($path, "\\:\0") === false &&
        !preg_match('~(?:^|/)\.|//|[\x00-\x1f\x7f]~', $path) &&
        preg_match('~\.(webp|jpe?g|png|gif|avif)$~iD', $path) === 1;
}

function coupleImageRoot(): string
{
    return defined('LOVENEST_IMAGE_ROOT') ? LOVENEST_IMAGE_ROOT : dirname(__DIR__) . '/images';
}

function coupleImageFile(string $path): ?string
{
    $file = str_replace('/', DIRECTORY_SEPARATOR, coupleImageRoot());
    if (!coupleValidPhotoPath($path) || is_link($file)) {
        return null;
    }
    if (PHP_OS_FAMILY === 'Windows' && realpath($file) &&
        strcasecmp((string) realpath($file), $file) !== 0) {
        return null;
    }
    foreach (explode('/', $path) as $part) {
        $file .= DIRECTORY_SEPARATOR . $part;
        if (is_link($file) || (PHP_OS_FAMILY === 'Windows' && realpath($file) &&
            strcasecmp((string) realpath($file), $file) !== 0)) {
            return null;
        }
    }
    return $file;
}

function coupleImageType(string $file): ?string
{
    $type = is_file($file) ? @getimagesize($file) : false;
    return $type && in_array($type[2], [IMAGETYPE_WEBP, IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_AVIF], true)
        ? $type['mime'] : null;
}

function couplePhotoUrl(string $path): string
{
    return '/photo.php?path=' . rawurlencode($path);
}

function couplePhotoHosts(): array
{
    $hosts = [];
    foreach (explode(',', getenv('LOVENEST_PHOTO_HOSTS') ?: '') as $address) {
        $address = trim($address);
        if ($address !== '') {
            $hosts[] = strtolower((string) parse_url(str_contains($address, '://') ? $address : 'https://' . $address, PHP_URL_HOST));
        }
    }
    return array_values(array_filter(array_unique($hosts)));
}

function couplePhotoPaths(array $urls, array $hosts): array
{
    $paths = [];
    foreach ($urls as $url) {
        $path = is_string($url) ? couplePhotoPath($url, $hosts) : null;
        if ($path !== null) {
            if (PHP_OS_FAMILY === 'Windows' && ($file = coupleImageFile($path)) && ($real = realpath($file))) {
                $root = str_replace('/', DIRECTORY_SEPARATOR, coupleImageRoot());
                $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($root) + 1));
            }
            $paths[$path] = true;
        }
    }
    return array_keys($paths);
}

function couplePhotoPlan(array $paths, array $remaining): array
{
    $result = ['delete' => [], 'keep' => []];
    sort($paths, SORT_STRING);
    foreach (array_unique($paths) as $path) {
        $result[empty($remaining[$path]) ? 'delete' : 'keep'][] = $path;
    }
    return $result;
}

function couplePhotoUrls(string $kind, array $row): array
{
    if ($kind === 'article') {
        $stored = json_decode((string) ($row['articleimages'] ?? ''), true);
        $body = (string) $row['articletext'];
        $legacy = str_contains($body, '<') || str_contains($body, '![') ? little_parts($body)['images'] : [];
        return array_merge(is_array($stored) ? $stored : [], $legacy);
    }
    return [(string) $row[$kind === 'lovelist' ? 'imgurl' : 'imgUrl']];
}

function coupleRows(mysqli $db, string $kind): mysqli_result
{
    return $db->query(match ($kind) {
        'article' => 'SELECT * FROM article',
        'lovelist' => 'SELECT * FROM lovelist',
        'loveImg' => 'SELECT * FROM loveImg',
    });
}

function coupleReferences(mysqli $db, array $hosts, string $skipKind = '', int $skipId = 0): array
{
    $counts = [];
    foreach (['article', 'lovelist', 'loveImg'] as $kind) {
        foreach (coupleRows($db, $kind) as $row) {
            if ($kind === $skipKind && (int) $row['id'] === $skipId) {
                continue;
            }
            foreach (couplePhotoPaths(couplePhotoUrls($kind, $row), $hosts) as $path) {
                $counts[$path] = ($counts[$path] ?? 0) + 1;
            }
        }
    }
    foreach ($db->query('SELECT * FROM text LIMIT 1') as $settings) {
        foreach (couplePhotoPaths(array_values($settings), $hosts) as $path) {
            $counts[$path] = ($counts[$path] ?? 0) + 1;
        }
    }
    return $counts;
}

function coupleMediaLock(mysqli $db, callable $work): mixed
{
    // GET_LOCK is connection-scoped so commits do not release it during file cleanup.
    $owned = $db->query("SELECT GET_LOCK(CONCAT('lovenest:', MD5(DATABASE())), 10)")->fetch_row();
    if ((int) ($owned[0] ?? 0) !== 1) {
        throw new DomainException('站点正在处理照片，请稍后重试。', 503);
    }
    try {
        return $work();
    } finally {
        $db->query("SELECT RELEASE_LOCK(CONCAT('lovenest:', MD5(DATABASE())))");
    }
}

function coupleTransaction(mysqli $db, callable $work): mixed
{
    $db->begin_transaction();
    try {
        $result = $work();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function coupleMediaRow(mysqli $db, string $path): ?array
{
    return $db->execute_query('SELECT * FROM couple_photos WHERE path = ?', [$path])->fetch_assoc() ?: null;
}

function couplePublishPhotos(mysqli $db, array $paths, string $actor): void
{
    foreach ($paths as $path) {
        $photo = coupleMediaRow($db, $path);
        $file = coupleImageFile($path);
        if (!$file || !is_file($file) || !$photo || $photo['state'] === 'deleting' ||
            ($photo['state'] === 'pending' && $photo['uploader'] !== $actor)) {
            throw new DomainException('照片已失效或不可用，请重新选择照片。', 409);
        }
        if ($photo['state'] === 'pending') {
            $db->execute_query("UPDATE couple_photos SET state = 'public', uploader = NULL WHERE path = ?", [$path]);
        }
    }
}

function coupleQueueRemoval(mysqli $db, array $paths): array
{
    $queued = [];
    foreach ($paths as $path) {
        $db->execute_query("UPDATE couple_photos SET state = 'deleting', failure = NULL WHERE path = ? AND state = 'public'", [$path]);
        if ($db->affected_rows === 1) {
            $queued[] = $path;
        }
    }
    return $queued;
}

function coupleRemoveFiles(mysqli $db, array $paths): int
{
    $failed = 0;
    foreach ($paths as $path) {
        $photo = coupleMediaRow($db, $path);
        if (!$photo || $photo['state'] !== 'deleting') {
            continue;
        }
        $file = coupleImageFile($path);
        clearstatcache(true);
        if ($file !== null && (!file_exists($file) || (is_file($file) && @unlink($file)))) {
            $db->execute_query("DELETE FROM couple_photos WHERE path = ? AND state = 'deleting'", [$path]);
        } else {
            $db->execute_query('UPDATE couple_photos SET failure = ? WHERE path = ?', ['文件无法删除，请检查目录权限和路径。', $path]);
            $failed++;
        }
    }
    return $failed;
}

