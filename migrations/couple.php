<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/couple/media.php';

function coupleMigrationInventory(mysqli $db): array
{
    $root = coupleImageRoot();
    if (is_link($root) || !is_dir($root)) {
        throw new RuntimeException('上传目录不可用。');
    }
    $references = coupleReferences($db, couplePhotoHosts());
    $photos = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
        if (str_starts_with(basename($path), 'ln-managed-')) {
            continue;
        }
        $safe = coupleImageFile($path);
        if ($safe !== null && coupleImageType($safe)) {
            $photos[$path] = date('Y-m-d H:i:s', $file->getMTime());
        }
    }
    $settings = $db->query('SELECT boy, girl FROM text LIMIT 1')->fetch_assoc() ?: [];
    $owners = [];
    foreach ($db->query('SELECT id, articlename FROM article') as $row) {
        $owners[(int) $row['id']] = coupleOwner($row['articlename'], $settings);
    }
    return [$photos, $references, $owners];
}

function coupleMigration(mysqli $db, bool $apply): array
{
    return coupleMediaLock($db, function () use ($db, $apply): array {
        if (coupleReady($db)) {
            return ['ready' => true];
        }
        [$photos, $references, $owners] = coupleMigrationInventory($db);
        $summary = [
            'photos' => count($photos),
            'unattached' => count(array_diff_key($photos, $references)),
            'shared' => count(array_filter(array_intersect_key($references, $photos), static fn (int $n): bool => $n > 1)),
            'missing' => count(array_diff_key($references, $photos)),
            'boy' => count(array_keys($owners, 1, true)),
            'girl' => count(array_keys($owners, 2, true)),
            'unassigned' => count(array_keys($owners, null, true)),
        ];
        if (!$apply) {
            return $summary;
        }
        foreach (['article', 'lovelist', 'loveImg'] as $table) {
            $engine = $db->execute_query('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->fetch_row();
            if (strcasecmp((string) ($engine[0] ?? ''), 'InnoDB') !== 0) {
                $db->query("ALTER TABLE $table ENGINE=InnoDB");
            }
        }
        if (!$db->query("SHOW COLUMNS FROM article LIKE 'articleimages'")->fetch_row()) {
            $db->query('ALTER TABLE article ADD COLUMN articleimages LONGTEXT CHARACTER SET utf8mb4 NULL');
        }
        if (!$db->query("SHOW COLUMNS FROM article LIKE 'couple_owner'")->fetch_row()) {
            $db->query('ALTER TABLE article ADD COLUMN couple_owner TINYINT UNSIGNED NULL');
        }
        $db->query("CREATE TABLE IF NOT EXISTS couple_accounts (
            id TINYINT UNSIGNED PRIMARY KEY,
            username VARCHAR(64) CHARACTER SET ascii COLLATE ascii_general_ci NULL UNIQUE,
            password_hash VARCHAR(255) CHARACTER SET ascii NULL,
            session_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL
        ) ENGINE=InnoDB");
        $db->query("CREATE TABLE IF NOT EXISTS couple_photos (
            path VARCHAR(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin PRIMARY KEY,
            state ENUM('pending','public','deleting') NOT NULL,
            uploader CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
            description VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            failure VARCHAR(255) NULL,
            INDEX (state, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->query('CREATE TABLE IF NOT EXISTS couple_ready (id TINYINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
        coupleTransaction($db, function () use ($db, $photos, $owners): void {
            $db->query('INSERT INTO couple_accounts (id) VALUES (1), (2)');
            foreach ($owners as $id => $owner) {
                $db->execute_query('UPDATE article SET couple_owner = ? WHERE id = ?', [$owner, $id]);
            }
            foreach ($photos as $path => $date) {
                $db->execute_query("INSERT INTO couple_photos (path, state, created_at) VALUES (?, 'public', ?)", [$path, $date]);
            }
            $db->query('INSERT INTO couple_ready (id) VALUES (1)');
        });
        return $summary + ['ready' => true];
    });
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (array_diff(array_slice($argv, 1), ['--apply'])) {
        fwrite(STDERR, "用法 php migrations/couple.php [--apply]\n");
        exit(1);
    }
    require dirname(__DIR__) . '/admin/connect.php';
    try {
        echo json_encode(coupleMigration($connect, in_array('--apply', $argv, true)), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(1);
    }
}

