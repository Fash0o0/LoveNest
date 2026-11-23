<?php
declare(strict_types=1);

function coupleReady(mysqli $db): bool
{
    try {
        return (bool) $db->query('SELECT id FROM couple_ready WHERE id = 1')->fetch_row();
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() !== 1146) {
            throw $error;
        }
        return false;
    }
}

function coupleSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_start(['use_strict_mode' => 1, 'cookie_httponly' => 1, 'cookie_samesite' => 'Lax', 'cookie_secure' => $secure]);
    }
}

function coupleToken(): string
{
    coupleSession();
    return $_SESSION['album_csrf'] ??= bin2hex(random_bytes(32));
}

function coupleCheckPost(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new DomainException('请使用页面上的按钮提交。', 405);
    }
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals(coupleToken(), $token)) {
        throw new DomainException('页面已失效，请刷新后重试。', 403);
    }
}

function coupleMember(mysqli $db, bool $lock = false): int
{
    $session = $_SESSION['couple_member'] ?? null;
    if (!is_array($session) || !coupleReady($db)) {
        return 0;
    }
    $sql = 'SELECT id FROM couple_accounts WHERE id = ? AND session_key = ?';
    $row = $db->execute_query($sql . ($lock ? ' FOR UPDATE' : ''), $session)->fetch_row();
    return $row ? (int) $row[0] : 0;
}

function coupleAdmin(mysqli $db): bool
{
    $name = $_SESSION['loginadmin'] ?? null;
    return is_string($name) && $name !== '' &&
        (bool) $db->execute_query('SELECT id FROM login WHERE user = ? LIMIT 1', [$name])->fetch_row();
}

function coupleOwner(string $author, array $settings): ?int
{
    $decode = static fn (string $name): string => trim(html_entity_decode($name, ENT_QUOTES, 'UTF-8'));
    $author = $decode($author);
    $matches = [];
    foreach ([1 => 'boy', 2 => 'girl'] as $id => $field) {
        if ($author !== '' && $author === $decode((string) ($settings[$field] ?? ''))) {
            $matches[] = $id;
        }
    }
    return count($matches) === 1 ? $matches[0] : null;
}

function coupleCanEditMoment(int $member, ?int $owner): bool
{
    return $member > 0 && $owner === $member;
}

function coupleId(mixed $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new InvalidArgumentException('记录编号无效。');
    }
    return $id;
}

function coupleError(Throwable $error): array
{
    if ($error instanceof DomainException || $error instanceof InvalidArgumentException) {
        return [$error->getCode() >= 400 ? $error->getCode() : 400, $error->getMessage()];
    }
    error_log('LoveNest couple: ' . $error->getMessage());
    return [500, '暂时无法完成操作，请稍后重试。'];
}

