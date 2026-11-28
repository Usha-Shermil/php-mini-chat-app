<?php
declare(strict_types=1);

require __DIR__ . '/server.php';

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    session_name('commonroom');
    session_start([
        'use_strict_mode' => 1,
        'cookie_httponly' => true,
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_samesite' => 'Lax',
        'cookie_path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/',
    ]);
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $action = $_GET['action'] ?? 'session';
    $methods = ['session' => 'GET', 'register' => 'POST', 'login' => 'POST', 'logout' => 'POST',
        'room' => 'GET', 'members' => 'GET', 'send' => 'POST', 'avatar' => 'GET'];
    if (!is_string($action) || !isset($methods[$action])) {
        fail('Unknown action.', 404);
    }
    if ($_SERVER['REQUEST_METHOD'] !== $methods[$action]) {
        header('Allow: ' . $methods[$action]);
        fail('Unsupported request method.', 405);
    }
    if ($methods[$action] === 'POST' && !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        fail('Your session changed. Reload the page and try again.', 403);
    }
    $id = $_SESSION['user'] ?? null;
    if ($action === 'session') {
        respond(['user' => $id, 'csrf' => $_SESSION['csrf']]);
    }
    if (!$id && !in_array($action, ['login', 'register'], true)) {
        fail('Log in to enter the room.', 401);
    }
    $db = database();

    if ($action === 'register' || $action === 'login') {
        if ($id) {
            fail('You are already logged in. Reload to enter the room.', 409);
        }
        $email = strtolower(field('email'));
        $password = field('password', false);
        if ($action === 'register') {
            $first = field('first_name');
            $last = field('last_name');
            if (!fits($first, 40) || !fits($last, 40)) {
                fail('Enter a first and last name of up to 40 characters each.', 422);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                fail('Enter a valid email address.', 422);
            }
            if (!preg_match('/\A.{8,}\z/us', $password) || strlen($password) > 72 || strpos($password, "\0") !== false) {
                fail('Use at least 8 characters and at most 72 bytes for your password.', 422);
            }
            [$photo, $mime] = accountPhoto();
            $stmt = $db->prepare('INSERT INTO users(name, email, password_hash, avatar, avatar_type)
                VALUES (?, ?, ?, ?, ?) ON CONFLICT(email) DO NOTHING');
            $stmt->execute([$first . ' ' . $last, $email, password_hash($password, PASSWORD_DEFAULT), $photo, $mime]);
            if (!$stmt->rowCount()) {
                fail('This email is already registered. Log in to continue.', 409);
            }
            $id = (int)$db->lastInsertId();
        } else {
            $stmt = $db->prepare('SELECT id, password_hash FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $account = $stmt->fetch();
            if (!$account || strlen($password) > 72 || strpos($password, "\0") !== false || !password_verify($password, $account['password_hash'])) {
                fail('The email or password is incorrect.', 401);
            }
            $id = (int)$account['id'];
        }
        startAccount($id);
        $db->prepare('DELETE FROM presence WHERE seen_at < ?')->execute([time() - 60]);
        heartbeat($db, $id);
        respond(['user' => $id, 'csrf' => $_SESSION['csrf']]);
    }

    if ($action === 'logout') {
        $db->prepare('DELETE FROM presence WHERE token = ?')->execute([$_SESSION['presence']]);
        $_SESSION = [];
        setcookie(session_name(), '', ['expires' => 1, 'path' => session_get_cookie_params()['path']]);
        session_destroy();
        respond(['ok' => true]);
    }
    if ($action === 'avatar') {
        $stmt = $db->prepare('SELECT avatar, avatar_type FROM users WHERE id = ? AND avatar_type IS NOT NULL');
        $stmt->execute([filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)]);
        $photo = $stmt->fetch();
        if (!$photo) {
            fail('Photo unavailable.', 404);
        }
        header('Content-Type: ' . $photo['avatar_type']);
        header("Content-Security-Policy: default-src 'none'; sandbox");
        echo $photo['avatar'];
        exit;
    }
    heartbeat($db, $id);
    if ($action === 'send') {
        $body = field('body');
        $key = field('key');
        if (!fits($body, 2000) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            fail('Enter a message of up to 2,000 characters.', 422);
        }
        $stmt = $db->prepare('INSERT INTO messages(user_id, body, sent_at, client_key) VALUES (?, ?, ?, ?)
            ON CONFLICT(user_id, client_key) DO NOTHING');
        $stmt->execute([$id, $body, time(), $key]);
        respond(['ok' => true]);
    }
    $members = onlineMembers($db);
    if ($action === 'members') {
        respond(['members' => $members]);
    }
    $select = 'SELECT m.id, m.user_id, m.body, m.sent_at, u.name, u.avatar_type IS NOT NULL AS has_avatar
        FROM messages m JOIN users u ON u.id = m.user_id ';
    if (isset($_GET['after'])) {
        $after = filter_input(INPUT_GET, 'after', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($after === false || $after === null) {
            fail('Invalid message cursor.', 422);
        }
        $stmt = $db->prepare($select . 'WHERE m.id > ? ORDER BY m.id LIMIT 50');
        $stmt->execute([$after]);
        $messages = $stmt->fetchAll();
    } else {
        $messages = array_reverse($db->query($select . 'ORDER BY m.id DESC LIMIT 50')->fetchAll());
    }
    respond(['members' => $members, 'messages' => $messages]);
} catch (Throwable $error) {
    error_log('Common Room: ' . $error->getMessage());
    fail('The chat server is unavailable. Check PHP and the data directory setup in the README.', 503);
}
