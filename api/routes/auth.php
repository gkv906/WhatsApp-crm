<?php
// routes/auth.php — login, register, me, logout
$action = $parts[1] ?? '';

if ($method === 'POST' && $action === 'login') {
    $b = body();
    $email    = trim($b['email'] ?? '');
    $password = $b['password'] ?? '';
    if (!$email || !$password) json_err('Email and password required');

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_err('Invalid email or password', 401);
    }

    $token = jwt_encode([
        'sub'   => $user['id'],
        'email' => $user['email'],
        'role'  => $user['role'],
        'exp'   => time() + 86400 * 7,
    ]);
    json_ok(['token' => $token, 'user' => [
        'id'           => $user['id'],
        'email'        => $user['email'],
        'display_name' => $user['display_name'],
        'role'         => $user['role'],
    ]]);
}

if ($method === 'POST' && $action === 'register') {
    $b = body();
    $email    = trim($b['email'] ?? '');
    $password = $b['password'] ?? '';
    $name     = trim($b['display_name'] ?? $b['name'] ?? '');
    if (!$email || !$password) json_err('Email and password required');
    if (strlen($password) < 6)  json_err('Password must be at least 6 characters');

    $pdo = db();
    $exists = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $exists->execute([$email]);
    if ($exists->fetch()) json_err('Email already registered', 409);

    // First user gets super_admin, rest get support
    $countRow = $pdo->query('SELECT COUNT(*) as n FROM users')->fetch();
    $role = ($countRow['n'] == 0) ? 'super_admin' : 'support';

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $id   = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO users (id, email, display_name, password_hash, role) VALUES (?,?,?,?,?)')
        ->execute([$id, $email, $name ?: explode('@', $email)[0], $hash, $role]);

    $token = jwt_encode([
        'sub'   => $id,
        'email' => $email,
        'role'  => $role,
        'exp'   => time() + 86400 * 7,
    ]);
    json_ok(['token' => $token, 'user' => [
        'id'           => $id,
        'email'        => $email,
        'display_name' => $name,
        'role'         => $role,
    ]], 201);
}

if ($method === 'GET' && $action === 'me') {
    $u = auth_user();
    $stmt = db()->prepare('SELECT id, email, display_name, role, created_at FROM users WHERE id = ?');
    $stmt->execute([$u['sub']]);
    $user = $stmt->fetch();
    if (!$user) json_err('User not found', 404);
    json_ok($user);
}

json_err('Not found', 404);
