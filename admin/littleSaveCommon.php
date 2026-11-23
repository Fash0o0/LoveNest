<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/little-service.php';
require_once __DIR__ . '/albumUploadCommon.php';

function little_save(mysqli $connection, array $input, int $id = 0, string $oldAuthor = ''): int
{
    $result = $connection->query('SELECT boy, girl FROM text LIMIT 1');
    $settings = $result ? $result->fetch_assoc() : [];
    $names = array_map(static fn(string $person): string => html_entity_decode((string) ($settings[$person] ?? ''), ENT_QUOTES, 'UTF-8'), ['boy', 'girl']);
    if ($id) $names[] = html_entity_decode($oldAuthor, ENT_QUOTES, 'UTF-8');
    $data = little_validate($input, $names);
    $json = json_encode($data['images'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $author = little_escape($data['author']);
    if (preg_match_all('/./us', $author) > 20) throw new InvalidArgumentException('发布者名称超过数据库允许长度。');
    if ($id > 0) {
        $stmt = $connection->prepare('UPDATE article SET articletitle = ?, articletext = ?, articletime = ?, articlename = ?, articleimages = ? WHERE id = ?');
        $stmt->bind_param('sssssi', $data['title'], $data['body'], $data['date'], $author, $json, $id);
    } else {
        $stmt = $connection->prepare('INSERT INTO article (articletitle, articletext, articletime, articlename, articleimages) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('sssss', $data['title'], $data['body'], $data['date'], $author, $json);
    }
    if (!$stmt->execute()) throw new RuntimeException('点滴保存失败，请稍后重试。');
    $stmt->close();
    return $id ?: (int) $connection->insert_id;
}

function little_save_response(int $id = 0): void
{
    $connection = albumAuthorizeRequest();
    try {
        coupleMomentSave($connection, $id, true);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo '1';
    } catch (Throwable $error) {
        [$status, $message] = coupleError($error);
        albumFailure($message, $status);
    }
}
