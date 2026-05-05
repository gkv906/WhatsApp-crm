<?php
// routes/products.php
$u = auth_user();

if ($method === 'GET') {
    $id = $_GET['id'] ?? null;
    $pdo = db();
    
    // Ensure table exists
    try {
        $pdo->query('SELECT 1 FROM product_info LIMIT 1');
    } catch(Exception $e) {
        // Run schema for product_info
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS product_info (
              id VARCHAR(64) PRIMARY KEY,
              name VARCHAR(255) NOT NULL,
              sku VARCHAR(100) UNIQUE NOT NULL,
              category VARCHAR(255),
              fabric VARCHAR(255),
              work VARCHAR(255),
              size VARCHAR(255),
              color VARCHAR(255),
              price DECIMAL(10,2) NOT NULL,
              stock INT DEFAULT 0,
              main_image TEXT,
              gallery_images TEXT,
              video TEXT,
              catalogue_pdf TEXT,
              description TEXT,
              google_drive_link TEXT,
              active TINYINT(1) DEFAULT 1,
              created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }
    
    try { $pdo->exec('ALTER TABLE product_info ADD COLUMN active TINYINT(1) DEFAULT 1'); } catch(Exception $x){}

    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM product_info WHERE id=?');
        $stmt->execute([$id]);
        json_ok($stmt->fetch() ?: (object)[]);
    } else {
        $stmt = $pdo->query('SELECT * FROM product_info ORDER BY created_at DESC');
        json_ok($stmt->fetchAll());
    }
}

if ($method === 'POST') {
    $b = body();
    $action = $_GET['action'] ?? '';
    
    if ($action === 'delete') {
        $id = $_GET['id'] ?? null;
        if ($id) {
            db()->prepare('DELETE FROM product_info WHERE id=?')->execute([$id]);
            json_ok(['deleted' => true]);
        }
        json_err('ID required');
    }

    $id = bin2hex(random_bytes(16));
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO product_info (id, name, sku, description, price, stock, main_image, gallery_images, video, color, active) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        $id,
        $b['name'] ?? 'Unnamed',
        $b['sku'] ?? "PRD-" . rand(1000,9999),
        $b['description'] ?? null,
        floatval($b['price'] ?? 0),
        intval($b['stock'] ?? 0),
        $b['main_image'] ?? null,
        $b['gallery_images'] ?? null,
        $b['video'] ?? null,
        $b['color'] ?? null,
        isset($b['active']) ? (int)$b['active'] : 1
    ]);
    
    $stmt = $pdo->prepare('SELECT * FROM product_info WHERE id=?');
    $stmt->execute([$id]);
    json_ok($stmt->fetch());
}

if ($method === 'PATCH' || $method === 'PUT') {
    $id = $_GET['id'] ?? null;
    if (!$id) json_err('ID required');
    $b = body();
    
    $fields = [];
    $vals = [];
    
    $allowed = ['name', 'sku', 'description', 'price', 'stock', 'main_image', 'gallery_images', 'video', 'color', 'active'];
    foreach ($allowed as $col) {
        if (array_key_exists($col, $b)) {
            $fields[] = "$col=?";
            // Cast numeric fields properly
            if ($col === 'price') $vals[] = floatval($b[$col]);
            elseif ($col === 'stock') $vals[] = intval($b[$col]);
            elseif ($col === 'active') $vals[] = intval($b[$col]);
            else $vals[] = $b[$col];
        }
    }
    
    if ($fields) {
        $vals[] = $id;
        db()->prepare('UPDATE product_info SET ' . implode(',', $fields) . ' WHERE id=?')->execute($vals);
    }
    
    $stmt = db()->prepare('SELECT * FROM product_info WHERE id=?');
    $stmt->execute([$id]);
    json_ok($stmt->fetch());
}

if ($method === 'DELETE') {
    $id = $_GET['id'] ?? null;
    if ($id) {
        db()->prepare('DELETE FROM product_info WHERE id=?')->execute([$id]);
        json_ok(['deleted' => true]);
    }
    json_err('ID required');
}
