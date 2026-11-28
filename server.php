<?php
declare(strict_types=1);

function respond(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

function fail(string $message, int $status): void
{
    respond(['error' => $message], $status);
}

function database(): PDO
{
    $root = realpath($_SERVER['DOCUMENT_ROOT']);
    $dir = getenv('CHAT_DATA_DIR') ?: dirname($root) . '/commonroom-data';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create the chat data directory.');
    }
    $path = realpath($dir);
    $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $inside = PHP_OS_FAMILY === 'Windows'
        ? stripos($path . DIRECTORY_SEPARATOR, $rootPrefix) === 0
        : strpos($path . DIRECTORY_SEPARATOR, $rootPrefix) === 0;
    if ($inside) {
        throw new RuntimeException('CHAT_DATA_DIR must be outside the web document root.');
    }
    $db = new PDO('sqlite:' . $path . '/commonroom.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    if (!(int)$db->query('PRAGMA user_version')->fetchColumn()) {
        $db->beginTransaction();
        $db->exec('CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL, avatar BLOB, avatar_type TEXT
        );
        CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id),
            body TEXT NOT NULL, sent_at INTEGER NOT NULL, client_key TEXT NOT NULL,
            UNIQUE(user_id, client_key)
        );
        CREATE TABLE IF NOT EXISTS presence (
            token TEXT PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id), seen_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS presence_seen ON presence(seen_at);
        PRAGMA user_version = 1');
        $db->commit();
    }
    return $db;
}

function field(string $key, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || !preg_match('//u', $value)) {
        fail('The form contains invalid text.', 422);
    }
    return $trim ? trim($value) : $value;
}

function fits(string $value, int $max): bool
{
    return $value !== '' && preg_match('/\A.{1,' . $max . '}\z/us', $value) === 1;
}

function accountPhoto(): array
{
    $file = $_FILES['avatar'] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 524288 || !is_uploaded_file($file['tmp_name'])) {
        fail('Choose a PNG or JPEG under 512 KB.', 422);
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg'], true) || max($info[0], $info[1]) > 2048) {
        fail('Choose a PNG or JPEG up to 2048 pixels per side.', 422);
    }
    return [file_get_contents($file['tmp_name']), $info['mime']];
}

function startAccount(int $id): void
{
    session_regenerate_id(true);
    $_SESSION = ['user' => $id, 'csrf' => bin2hex(random_bytes(32)), 'presence' => bin2hex(random_bytes(24))];
}

// Each browser session has its own heartbeat so signing out on one device
// preserves the online status of another device signed in to the same account.
function heartbeat(PDO $db, int $id): void
{
    $stmt = $db->prepare('INSERT INTO presence(token, user_id, seen_at) VALUES (?, ?, ?)
        ON CONFLICT(token) DO UPDATE SET seen_at = excluded.seen_at');
    $stmt->execute([$_SESSION['presence'], $id, time()]);
}

function onlineMembers(PDO $db): array
{
    $stmt = $db->prepare('SELECT DISTINCT u.id, u.name, u.avatar_type IS NOT NULL AS has_avatar
        FROM presence p JOIN users u ON u.id = p.user_id WHERE p.seen_at >= ? ORDER BY u.name COLLATE NOCASE, u.id');
    $stmt->execute([time() - 60]);
    return $stmt->fetchAll();
}
