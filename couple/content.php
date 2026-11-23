<?php
declare(strict_types=1);

require_once __DIR__ . '/media.php';

function coupleContentRow(mysqli $db, string $kind, int $id): array
{
    $sql = match ($kind) {
        'article' => 'SELECT * FROM article WHERE id = ?',
        'lovelist' => 'SELECT * FROM lovelist WHERE id = ?',
        'loveImg' => 'SELECT * FROM loveImg WHERE id = ?',
    };
    $row = $db->execute_query($sql, [$id])->fetch_assoc();
    if (!$row) {
        throw new DomainException('这条记录已经不存在。', 404);
    }
    return $row;
}

function coupleContentPermission(mysqli $db, string $kind, array $row, bool $admin, bool $lock = false): int
{
    if ($admin) {
        if (!coupleAdmin($db)) {
            throw new DomainException('请重新登录管理后台。', 401);
        }
        return 0;
    }
    $member = coupleMember($db, $lock);
    if (!$member) {
        throw new DomainException('请先登录情侣账号。', 401);
    }
    if ($kind === 'loveImg' || ($kind === 'article' && $row && !coupleCanEditMoment($member, isset($row['couple_owner']) ? (int) $row['couple_owner'] : null))) {
        throw new DomainException('你没有权限操作这条记录。', 403);
    }
    return $member;
}

function coupleUploadActor(bool $admin): string
{
    $nonce = $_SESSION['couple_upload_nonce'] ??= bin2hex(random_bytes(16));
    $key = $admin ? ['admin', $_SESSION['loginadmin']] : $_SESSION['couple_member'];
    return hash('sha256', json_encode([$key, $nonce], JSON_THROW_ON_ERROR));
}

function coupleRequireReady(mysqli $db): void
{
    if (!coupleReady($db)) {
        throw new DomainException('请由管理员完成情侣功能的数据库迁移。', 503);
    }
}

function coupleSaveContent(mysqli $db, string $kind, int $id, bool $admin, callable $save): int
{
    coupleRequireReady($db);
    return coupleMediaLock($db, function () use ($db, $kind, $id, $admin, $save): int {
        [$saved, $queued] = coupleTransaction($db, function () use ($db, $kind, $id, $admin, $save): array {
            $old = $id ? coupleContentRow($db, $kind, $id) : [];
            $member = coupleContentPermission($db, $kind, $old, $admin, true);
            $hosts = couplePhotoHosts();
            $before = $old ? couplePhotoPaths(couplePhotoUrls($kind, $old), $hosts) : [];
            $saved = $save($old, $member);
            $after = couplePhotoPaths(couplePhotoUrls($kind, coupleContentRow($db, $kind, $saved)), $hosts);
            couplePublishPhotos($db, array_values(array_diff($after, $before)), coupleUploadActor($admin));
            $removed = array_values(array_diff($before, $after));
            $queued = $removed ? coupleQueueRemoval($db, couplePhotoPlan($removed, coupleReferences($db, $hosts))['delete']) : [];
            return [$saved, $queued];
        });
        if (coupleRemoveFiles($db, $queued)) {
            $_SESSION['couple_notice'] = '内容已保存，有照片等待管理员重试清理。';
        }
        return $saved;
    });
}

function coupleDeletePreview(mysqli $db, string $kind, int $id, bool $admin, bool $lock = false): array
{
    coupleRequireReady($db);
    $row = coupleContentRow($db, $kind, $id);
    coupleContentPermission($db, $kind, $row, $admin, $lock);
    $hosts = couplePhotoHosts();
    $paths = couplePhotoPaths(couplePhotoUrls($kind, $row), $hosts);
    $paths = array_values(array_filter($paths, static fn (string $path): bool => (coupleMediaRow($db, $path)['state'] ?? '') === 'public'));
    $photos = couplePhotoPlan($paths, $paths ? coupleReferences($db, $hosts, $kind, $id) : []);
    $signature = hash_hmac('sha256', serialize([$kind, $id, $admin, $row, $photos]), coupleToken());
    return [$row, $photos, $signature];
}

function coupleDeleteContent(mysqli $db, string $kind, int $id, bool $admin, string $signature): int
{
    return coupleMediaLock($db, function () use ($db, $kind, $id, $admin, $signature): int {
        $queued = coupleTransaction($db, function () use ($db, $kind, $id, $admin, $signature): array {
            [, $photos, $latest] = coupleDeletePreview($db, $kind, $id, $admin, true);
            if (!hash_equals($latest, $signature)) {
                throw new DomainException('记录或照片引用已改变，请重新核对并确认删除。', 409);
            }
            $db->execute_query(match ($kind) {
                'article' => 'DELETE FROM article WHERE id = ?',
                'lovelist' => 'DELETE FROM lovelist WHERE id = ?',
                'loveImg' => 'DELETE FROM loveImg WHERE id = ?',
            }, [$id]);
            return coupleQueueRemoval($db, $photos['delete']);
        });
        return coupleRemoveFiles($db, $queued);
    });
}

function coupleListSave(mysqli $db, int $id, bool $admin, string $field): int
{
    require_once dirname(__DIR__) . '/admin/listPhotoCommon.php';
    [$name, $icon, $image] = listPhotoValues($field);
    return coupleSaveContent($db, 'lovelist', $id, $admin, static function () use ($db, $id, $name, $icon, $image): int {
        if ($id) {
            $db->execute_query('UPDATE lovelist SET eventname = ?, icon = ?, imgurl = ? WHERE id = ?', [$name, $icon, $image, $id]);
            return $id;
        }
        $db->execute_query('INSERT INTO lovelist (eventname, icon, imgurl) VALUES (?, ?, ?)', [$name, $icon, $image]);
        return (int) $db->insert_id;
    });
}

function coupleMomentSave(mysqli $db, int $id, bool $admin): int
{
    require_once dirname(__DIR__) . '/admin/littleSaveCommon.php';
    return coupleSaveContent($db, 'article', $id, $admin, static function (array $old, int $member) use ($db, $id, $admin): int {
        $input = $_POST;
        $settings = $db->query('SELECT boy, girl FROM text LIMIT 1')->fetch_assoc() ?: [];
        if ($admin) {
            $chosen = $input['couple_owner'] ?? '';
            $owner = match ($chosen) {
                '1' => 1, '2' => 2, '0' => null,
                '' => isset($old['couple_owner']) ? (int) $old['couple_owner'] : null,
                default => throw new InvalidArgumentException('点滴归属无效。'),
            };
        } else {
            $owner = $member;
        }
        if ($owner) {
            $input['articlename'] = trim(html_entity_decode((string) ($settings[$owner === 1 ? 'boy' : 'girl'] ?? ''), ENT_QUOTES, 'UTF-8'));
        }
        $saved = little_save($db, $input, $id, (string) ($old['articlename'] ?? ''));
        $db->execute_query('UPDATE article SET couple_owner = ? WHERE id = ?', [$owner, $saved]);
        return $saved;
    });
}

function coupleAlbumSave(mysqli $db, int $id): int
{
    [$date, $description] = albumMetadata();
    $url = is_string($_POST['imgUrl'] ?? null) ? little_safe_url($_POST['imgUrl']) : '';
    $local = couplePhotoPath($url, couplePhotoHosts());
    if ($url === '' || ($local === null && !preg_match('~^https?://~i', $url))) {
        throw new InvalidArgumentException('请上传照片或填写有效图片地址。');
    }
    $url = little_escape($url);
    $description = little_escape($description);
    if (preg_match_all('/./us', $url) > 200 || preg_match_all('/./us', $description) > 50) {
        throw new InvalidArgumentException('图片地址或描述过长。');
    }
    return coupleSaveContent($db, 'loveImg', $id, true, static function () use ($db, $id, $date, $description, $url): int {
        if ($id) {
            $db->execute_query('UPDATE loveImg SET imgDatd = ?, imgText = ?, imgUrl = ? WHERE id = ?', [$date, $description, $url, $id]);
            return $id;
        }
        $db->execute_query('INSERT INTO loveImg (imgDatd, imgText, imgUrl) VALUES (?, ?, ?)', [$date, $description, $url]);
        return (int) $db->insert_id;
    });
}

function coupleListStatus(mysqli $db, int $id, int $value): void
{
    coupleRequireReady($db);
    coupleMediaLock($db, function () use ($db, $id, $value): void {
        coupleTransaction($db, function () use ($db, $id, $value): void {
            $row = coupleContentRow($db, 'lovelist', $id);
            coupleContentPermission($db, 'lovelist', $row, false, true);
            $db->execute_query('UPDATE lovelist SET icon = ? WHERE id = ?', [$value, $id]);
        });
    });
}

