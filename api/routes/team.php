<?php
// php-backend/routes/team.php

if ($method === 'GET') {
    $stmt = $pdo->query("SELECT id, email, display_name, role, created_at FROM users ORDER BY created_at DESC");
    echo json_encode($stmt->fetchAll());
    exit;
}

if ($method === 'POST') {
    // Only super_admin can add team members
    if ($user['role'] !== 'super_admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Only Super Admin can manage team']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $pass = $data['password'] ?? '';
    $name = trim($data['display_name'] ?? 'Team Member');
    $role = $data['role'] ?? 'support';
    
    if (!$email || !$pass) {
        http_response_code(400);
        echo json_encode(['error' => 'Email and password required']);
        exit;
    }
    
    $id = bin2hex(random_bytes(16));
    $hash = password_hash($pass, PASSWORD_BCRYPT);
    
    try {
        $stmt = $pdo->prepare("INSERT INTO users (id, email, display_name, password_hash, role) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$id, $email, $name, $hash, $role]);
        echo json_encode(['id' => $id, 'email' => $email, 'display_name' => $name, 'role' => $role]);
    } catch (PDOException $e) {
        http_response_code(400);
        echo json_encode(['error' => 'Email already exists']);
    }
    exit;
}

if ($method === 'DELETE') {
    if ($user['role'] !== 'super_admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden']);
        exit;
    }
    $id = $parts[1] ?? '';
    if ($id === $user['id']) {
        http_response_code(400);
        echo json_encode(['error' => 'Cannot delete yourself']);
        exit;
    }
    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
    echo json_encode(['deleted' => true]);
    exit;
}
