<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(['code' => 1, 'message' => '仅支持POST'], 405);
$data = request_json();
$action = (string) ($data['action'] ?? '');

if ($action === 'register') {
    if (is_logged_in()) json_response(['code' => 1, 'message' => '请先退出当前账号再注册'], 409);
    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');
    $confirm = (string) ($data['confirm_password'] ?? '');
    if ($username === '' || $password === '' || $confirm === '') json_response(['code' => 1, 'message' => '请填写用户名和两次密码'], 422);
    if (mb_strlen($username) < 3 || mb_strlen($username) > 30 || preg_match('/^[\p{L}\p{N}_-]+$/u', $username) !== 1) {
        json_response(['code' => 1, 'message' => '用户名需为3至30位，只能使用中文、字母、数字、下划线或短横线'], 422);
    }
    if (strlen($password) < 8 || strlen($password) > 72) json_response(['code' => 1, 'message' => '密码长度需为8至72位'], 422);
    if ($password !== $confirm) json_response(['code' => 1, 'message' => '两次输入的密码不一致'], 422);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO users(username,password_hash) VALUES(?,?)');
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
        $userId = (int) $pdo->lastInsertId();
        $apiToken = bin2hex(random_bytes(24));
        $pdo->prepare('INSERT INTO api_tokens(user_id,name,token_hash,token_ciphertext,token_prefix) VALUES(?,?,?,?,?)')
            ->execute([$userId, '我的 iPhone', hash('sha256', $apiToken), encrypt_secret($apiToken), substr($apiToken, 0, 8)]);
        $pdo->commit();
        create_login_token($userId);
        json_response(['code' => 0, 'message' => '注册成功']);
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((string) $error->getCode() === '23000') json_response(['code' => 1, 'message' => '该用户名已被注册'], 409);
        error_log('pickup register error: ' . $error->getMessage());
        json_response(['code' => 1, 'message' => '注册失败，请稍后重试'], 500);
    }
}

if ($action === 'login') {
    if (is_logged_in()) json_response(['code' => 0, 'message' => '已经登录']);
    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');
    if ($username === '' || $password === '') json_response(['code' => 1, 'message' => '请填写用户名和密码'], 422);
    $stmt = db()->prepare('SELECT id,password_hash FROM users WHERE username=? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) json_response(['code' => 1, 'message' => '用户名或密码错误'], 401);
    create_login_token((int) $user['id']);
    json_response(['code' => 0, 'message' => '登录成功']);
}

require_login(true);
require_csrf();
if ($action === 'change_password') {
    $old = (string) ($data['old_password'] ?? '');
    $new = (string) ($data['new_password'] ?? '');
    $confirm = (string) ($data['confirm_password'] ?? '');
    if ($old === '' || $new === '' || $confirm === '') json_response(['code' => 1, 'message' => '请填写所有密码字段'], 422);
    if (strlen($new) < 8) json_response(['code' => 1, 'message' => '新密码至少8位'], 422);
    if ($new !== $confirm) json_response(['code' => 1, 'message' => '两次新密码不一致'], 422);
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id=?');
    $stmt->execute([current_user_id()]);
    if (!password_verify($old, (string) $stmt->fetchColumn())) json_response(['code' => 1, 'message' => '当前密码错误'], 422);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), current_user_id()]);
        $pdo->prepare('DELETE FROM login_tokens WHERE user_id=?')->execute([current_user_id()]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    setcookie(COOKIE_NAME, '', cookie_options(time() - 3600));
    $GLOBALS['_pickup_user'] = null;
    json_response(['code' => 0, 'message' => '密码修改成功，所有设备已退出登录', 'data' => ['logged_out' => true]]);
}
if ($action === 'logout') {
    logout_current_device();
    json_response(['code' => 0, 'message' => '已退出登录']);
}
json_response(['code' => 1, 'message' => '未知操作'], 400);
