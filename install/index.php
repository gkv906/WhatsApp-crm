<?php
session_start();
// Detect paths — works from /install/ subfolder OR /install/index.php
$apiDir    = realpath(__DIR__ . '/../../api') ?: dirname(__DIR__) . '/api';
if (!is_dir($apiDir)) $apiDir = dirname(dirname(__DIR__)) . '/public_html/api';
define('API_DIR',    $apiDir);
define('LOCK_FILE',  $apiDir . '/installed.lock');
define('API_CONFIG', $apiDir . '/config.php');
// Try to fix permissions automatically
@chmod($apiDir, 0755);
if (!file_exists(API_CONFIG)) @file_put_contents(API_CONFIG, "<?php\n");
@chmod(API_CONFIG, 0644);

// ── AJAX handlers ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    // Test DB connection
    if ($action === 'test_db') {
        $h = trim($_POST['h'] ?? 'localhost');
        $n = trim($_POST['n'] ?? '');
        $u = trim($_POST['u'] ?? '');
        $p = $_POST['p'] ?? '';
        try {
            $pdo = new PDO("mysql:host=$h;charset=utf8mb4", $u, $p, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$n` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $_SESSION['db'] = compact('h','n','u','p');
            echo json_encode(['ok'=>true,'msg'=>"Connected! Database '$n' ready."]);
        } catch (Exception $e) {
            echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
        }
        exit;
    }

    // Run schema
    if ($action === 'run_schema') {
        $db = $_SESSION['db'] ?? null;
        if (!$db) { echo json_encode(['ok'=>false,'msg'=>'Session expired. Go back to DB step.']); exit; }
        try {
            $pdo = new PDO("mysql:host={$db['h']};dbname={$db['n']};charset=utf8mb4", $db['u'], $db['p'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $sqlFile = API_DIR . '/schema.sql';
            if (!file_exists($sqlFile)) { echo json_encode(['ok'=>false,'msg'=>'schema.sql not found at: '.$sqlFile]); exit; }
            $sql = file_get_contents($sqlFile);
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $s) {
                if ($s) $pdo->exec($s);
            }
            echo json_encode(['ok'=>true,'msg'=>'All 11 tables created successfully!']);
        } catch (Exception $e) {
            echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
        }
        exit;
    }

    // Create admin
    if ($action === 'create_admin') {
        $db    = $_SESSION['db'] ?? null;
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['pass'] ?? '';
        $name  = trim($_POST['name'] ?? 'Admin');
        if (!$db)           { echo json_encode(['ok'=>false,'msg'=>'Session expired.']); exit; }
        if (!$email||!$pass){ echo json_encode(['ok'=>false,'msg'=>'Email and password required.']); exit; }
        if (strlen($pass)<6){ echo json_encode(['ok'=>false,'msg'=>'Password must be 6+ chars.']); exit; }
        try {
            $pdo = new PDO("mysql:host={$db['h']};dbname={$db['n']};charset=utf8mb4", $db['u'], $db['p'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            // Check if users exist
            $cnt = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($cnt > 0) { echo json_encode(['ok'=>false,'msg'=>'Admin already exists. Go to /auth to login.']); exit; }
            $id   = bin2hex(random_bytes(16));
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $pdo->prepare('INSERT INTO users(id,email,display_name,password_hash,role) VALUES(?,?,?,?,?)')->execute([$id,$email,$name,$hash,'super_admin']);
            // Write config
            $secret = bin2hex(random_bytes(32));
            $cfg  = "<?php\n";
            $cfg .= "define('DB_HOST', '{$db['h']}');\n";
            $cfg .= "define('DB_NAME', '{$db['n']}');\n";
            $cfg .= "define('DB_USER', '{$db['u']}');\n";
            $cfg .= "define('DB_PASS', '{$db['p']}');\n";
            $cfg .= "define('JWT_SECRET', '$secret');\n";
            $cfg .= "define('ALLOWED_ORIGIN', 'https://about.dtbrand.in');\n";
            file_put_contents(API_CONFIG, $cfg);
            file_put_contents(LOCK_FILE, date('c'));
            echo json_encode(['ok'=>true,'msg'=>'Super Admin created! Installation complete.']);
        } catch (Exception $e) {
            echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['ok'=>false,'msg'=>'Unknown action']);
    exit;
}

// Already installed
$installed = file_exists(LOCK_FILE);
// Check requirements
$reqs = [
  'PHP 8.0+' => PHP_VERSION_ID >= 80000,
  'PDO MySQL' => extension_loaded('pdo_mysql'),
  'cURL' => extension_loaded('curl'),
  'JSON' => extension_loaded('json'),
  'OpenSSL' => extension_loaded('openssl'),
  'config writable' => is_writable(API_CONFIG) || is_writable(API_DIR),
];
$allOk = !in_array(false, $reqs, true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>WhatsApp CRM — Install</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#060d1a;--card:#0f1929;--b:#1a2744;--g:#25d366;--g2:#128c5e;--t:#f1f5f9;--m:#64748b;--err:#f87171;--rad:16px}
body{background:var(--bg);color:var(--t);font-family:'Segoe UI',system-ui,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1.5rem}
.wrap{width:100%;max-width:560px}
/* Logo */
.logo{text-align:center;margin-bottom:2rem}
.logo .icon{width:56px;height:56px;background:linear-gradient(135deg,var(--g2),var(--g));border-radius:16px;display:inline-flex;align-items:center;justify-content:center;font-size:1.8rem;margin-bottom:.75rem;box-shadow:0 8px 32px rgba(37,211,102,.3)}
.logo h1{font-size:1.4rem;font-weight:800;background:linear-gradient(135deg,#fff,var(--g));-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.logo p{color:var(--m);font-size:.85rem;margin-top:.25rem}
/* Steps */
.steps{display:flex;margin-bottom:1.5rem;gap:0;border-radius:50px;background:var(--card);border:1px solid var(--b);padding:4px}
.st{flex:1;text-align:center;padding:.45rem;border-radius:50px;font-size:.7rem;color:var(--m);transition:.3s;cursor:default}
.st.active{background:linear-gradient(135deg,var(--g2),var(--g));color:#fff;font-weight:700;box-shadow:0 4px 15px rgba(37,211,102,.3)}
.st.done{color:var(--g);font-weight:600}
/* Progress */
.prog{height:3px;background:var(--b);border-radius:2px;margin-bottom:1.5rem;overflow:hidden}
.prog-bar{height:100%;background:linear-gradient(90deg,var(--g2),var(--g));transition:width .5s cubic-bezier(.4,0,.2,1)}
/* Card */
.card{background:var(--card);border:1px solid var(--b);border-radius:var(--rad);padding:2rem;box-shadow:0 32px 80px rgba(0,0,0,.6)}
.card h2{font-size:1.15rem;font-weight:700;margin-bottom:.25rem}
.card .sub{color:var(--m);font-size:.83rem;margin-bottom:1.5rem;line-height:1.5}
/* Alert */
.alert{padding:.8rem 1rem;border-radius:10px;font-size:.83rem;margin-bottom:1rem;line-height:1.5;display:none}
.alert.show{display:block}
.alert.err{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.25);color:var(--err)}
.alert.ok{background:rgba(37,211,102,.1);border:1px solid rgba(37,211,102,.25);color:#4ade80}
.alert.warn{background:rgba(251,191,36,.08);border:1px solid rgba(251,191,36,.2);color:#fbbf24}
/* Form */
.field{margin-bottom:1rem}
.field label{display:block;font-size:.78rem;color:var(--m);margin-bottom:.35rem;font-weight:500}
.field input{width:100%;padding:.7rem 1rem;background:#0a1525;border:1px solid var(--b);border-radius:10px;color:var(--t);font-size:.9rem;outline:none;transition:.2s}
.field input:focus{border-color:var(--g);box-shadow:0 0 0 3px rgba(37,211,102,.12)}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:.75rem}
/* Btn */
.btn{width:100%;padding:.85rem;border:none;border-radius:12px;font-size:.95rem;font-weight:700;cursor:pointer;background:linear-gradient(135deg,var(--g2),var(--g));color:#fff;transition:.2s;display:flex;align-items:center;justify-content:center;gap:.5rem;margin-top:1rem}
.btn:hover{opacity:.9;transform:translateY(-1px);box-shadow:0 8px 24px rgba(37,211,102,.3)}
.btn:disabled{opacity:.5;cursor:not-allowed;transform:none}
.btn-out{background:transparent;border:1px solid var(--g);color:var(--g);margin-top:.6rem}
/* Req list */
.req-list{list-style:none;display:grid;gap:.4rem}
.req-list li{display:flex;justify-content:space-between;padding:.55rem .8rem;background:#0a1525;border-radius:8px;font-size:.82rem;border:1px solid var(--b)}
.ok-badge{color:#4ade80;font-weight:700}
.fail-badge{color:var(--err);font-weight:700}
/* Spinner */
@keyframes spin{to{transform:rotate(360deg)}}
.spinner{width:18px;height:18px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite;display:none}
.btn.loading .spinner{display:inline-block}
.btn.loading .btn-txt{display:none}
/* Table list */
.tbl-list{display:grid;grid-template-columns:1fr 1fr;gap:.4rem;margin:.75rem 0}
.tbl-item{padding:.45rem .7rem;background:#0a1525;border:1px solid var(--b);border-radius:8px;font-size:.78rem;display:flex;align-items:center;gap:.4rem}
.tbl-item::before{content:'⬡';color:var(--g);font-size:.7rem}
/* Success */
.success-wrap{text-align:center;padding:1rem 0}
.success-icon{font-size:3.5rem;margin-bottom:.75rem;animation:pop .4s cubic-bezier(.4,0,.2,1)}
@keyframes pop{from{transform:scale(.5);opacity:0}to{transform:scale(1);opacity:1}}
.info-card{background:#0a1525;border:1px solid var(--b);border-radius:10px;padding:1rem;text-align:left;margin:.75rem 0;font-size:.8rem;line-height:2}
.info-card code{color:var(--g);word-break:break-all;font-family:monospace}
/* Step panels */
.panel{display:none}
.panel.active{display:block;animation:fadeIn .3s}
@keyframes fadeIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
</style>
</head>
<body>
<div class="wrap">

<div class="logo">
  <div class="icon">💬</div>
  <h1>WhatsApp CRM Installer</h1>
  <p>Full setup wizard — database, tables & admin account</p>
</div>

<div class="steps" id="stepBar">
  <div class="st active" id="s1">1. Check</div>
  <div class="st" id="s2">2. Database</div>
  <div class="st" id="s3">3. Tables</div>
  <div class="st" id="s4">4. Admin</div>
  <div class="st" id="s5">5. Done</div>
</div>
<div class="prog"><div class="prog-bar" id="progBar" style="width:10%"></div></div>

<?php if ($installed): ?>
<!-- Already installed -->
<div class="card" style="text-align:center">
  <div style="font-size:3rem;margin-bottom:1rem">🔒</div>
  <h2>Already Installed</h2>
  <p class="sub" style="margin-bottom:1.5rem">Installation lock found. Delete <code style="color:var(--g)">api/installed.lock</code> to reinstall.</p>
  <a href="/auth" style="display:block;text-decoration:none"><div class="btn">→ Go to Login</div></a>
</div>
<?php else: ?>

<div class="card">
  <div id="alertBox" class="alert"></div>

  <!-- STEP 1: Requirements -->
  <div class="panel active" id="p1">
    <h2>System Requirements</h2>
    <p class="sub">Checking your Hostinger server environment.</p>
    <ul class="req-list">
      <?php foreach ($reqs as $label => $ok): ?>
      <li>
        <span><?= htmlspecialchars($label) ?></span>
        <?php if ($ok): ?>
          <span class="ok-badge">✔ Pass</span>
        <?php else: ?>
          <span class="fail-badge">✘ Missing</span>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php if (!$allOk): ?>
    <div class="alert warn show" style="margin-top:1rem">⚠ <strong>config writable</strong> check failed — but the installer will attempt to write anyway. You can still continue.<br><small style="color:var(--m)">Path checked: <?= htmlspecialchars(API_DIR) ?></small></div>
    <?php endif; ?>
    <button class="btn" onclick="goStep(2)">
      <div class="spinner"></div><span class="btn-txt">→ Continue to Database Setup</span>
    </button>
  </div>

  <!-- STEP 2: Database -->
  <div class="panel" id="p2">
    <h2>Database Configuration</h2>
    <p class="sub">Enter your MySQL credentials. The installer creates the database automatically.</p>
    <div class="grid2">
      <div class="field"><label>DB Host</label><input id="dbHost" value="localhost"></div>
      <div class="field"><label>DB Port</label><input id="dbPort" value="3306"></div>
    </div>
    <div class="field"><label>Database Name</label><input id="dbName" value="u602484543_wcrm"></div>
    <div class="field"><label>DB Username</label><input id="dbUser" value="u602484543_wcrm"></div>
    <div class="field"><label>DB Password</label><input id="dbPass" type="password" placeholder="Your MySQL password"></div>
    <div class="alert warn show">💡 Create this DB &amp; user first in <strong>Hostinger hPanel → Databases → MySQL Databases</strong></div>
    <button class="btn" id="btnTestDB" onclick="testDB()">
      <div class="spinner"></div><span class="btn-txt">→ Test Connection &amp; Continue</span>
    </button>
    <button class="btn btn-out" onclick="goStep(1)">← Back</button>
  </div>

  <!-- STEP 3: Tables -->
  <div class="panel" id="p3">
    <h2>Create Database Tables</h2>
    <p class="sub">Creates all required tables in your MySQL database.</p>
    <div class="tbl-list">
      <?php foreach(['users','labels','customers','conversations','messages','templates','products','orders','bot_flows','webhook_logs','whatsapp_settings'] as $t): ?>
      <div class="tbl-item"><?= $t ?></div>
      <?php endforeach; ?>
    </div>
    <button class="btn" id="btnSchema" onclick="runSchema()">
      <div class="spinner"></div><span class="btn-txt">→ Create All 11 Tables</span>
    </button>
    <button class="btn btn-out" onclick="goStep(2)">← Back</button>
  </div>

  <!-- STEP 4: Admin -->
  <div class="panel" id="p4">
    <h2>Create Admin Account</h2>
    <p class="sub">This becomes your <strong>Super Admin</strong> — first account gets full access automatically.</p>
    <div class="field"><label>Your Name</label><input id="adminName" placeholder="e.g. Gautam"></div>
    <div class="field"><label>Email Address</label><input id="adminEmail" type="email" placeholder="admin@yourdomain.com"></div>
    <div class="field"><label>Password <span style="color:var(--m)">(min 6 chars)</span></label><input id="adminPass" type="password" placeholder="Strong password"></div>
    <button class="btn" id="btnAdmin" onclick="createAdmin()">
      <div class="spinner"></div><span class="btn-txt">→ Create Admin &amp; Finish</span>
    </button>
    <button class="btn btn-out" onclick="goStep(3)">← Back</button>
  </div>

  <!-- STEP 5: Done -->
  <div class="panel" id="p5">
    <div class="success-wrap">
      <div class="success-icon">🎉</div>
      <h2>Installation Complete!</h2>
      <p class="sub">WhatsApp CRM is ready. Your Super Admin account is active.</p>
      <div class="info-card">
        <strong>Admin Login:</strong> <code id="doneEmail"></code><br>
        <strong>API URL:</strong> <code>https://about.dtbrand.in/api</code><br>
        <strong>Webhook:</strong> <code>https://about.dtbrand.in/api/webhook</code>
      </div>
      <div class="alert err show" style="margin-bottom:1rem;text-align:left">🔐 <strong>Security:</strong> Delete the <code>/install/</code> folder from your server after logging in.</div>
      <a href="/auth" style="text-decoration:none;display:block"><div class="btn">→ Login to Admin Panel</div></a>
    </div>
  </div>
</div>
<?php endif; ?>

</div>

<script>
let curStep = 1;
const progs = [10,30,55,75,100];

function goStep(n) {
  document.getElementById('p'+curStep).classList.remove('active');
  document.getElementById('s'+curStep).classList.remove('active');
  document.getElementById('s'+curStep).classList.add('done');
  curStep = n;
  document.getElementById('p'+n).classList.add('active');
  document.getElementById('s'+n).classList.add('active');
  document.getElementById('progBar').style.width = progs[n-1]+'%';
  clearAlert();
}

function showAlert(msg, type) {
  const el = document.getElementById('alertBox');
  el.textContent = msg;
  el.className = 'alert show ' + type;
}
function clearAlert() {
  const el = document.getElementById('alertBox');
  el.className = 'alert';
}

function setLoading(btnId, on) {
  const btn = document.getElementById(btnId);
  if (on) btn.classList.add('loading'), btn.disabled = true;
  else btn.classList.remove('loading'), btn.disabled = false;
}

async function post(data) {
  const fd = new FormData();
  for (const [k,v] of Object.entries(data)) fd.append(k,v);
  const res = await fetch('', {method:'POST', body: fd});
  return res.json();
}

async function testDB() {
  clearAlert();
  setLoading('btnTestDB', true);
  try {
    const r = await post({
      action:'test_db',
      h: document.getElementById('dbHost').value,
      n: document.getElementById('dbName').value,
      u: document.getElementById('dbUser').value,
      p: document.getElementById('dbPass').value,
    });
    if (r.ok) { showAlert('✔ ' + r.msg, 'ok'); setTimeout(() => goStep(3), 800); }
    else showAlert('✘ ' + r.msg, 'err');
  } catch(e) { showAlert('Network error: '+e.message,'err'); }
  setLoading('btnTestDB', false);
}

async function runSchema() {
  clearAlert();
  setLoading('btnSchema', true);
  try {
    const r = await post({action:'run_schema'});
    if (r.ok) { showAlert('✔ ' + r.msg, 'ok'); setTimeout(() => goStep(4), 800); }
    else showAlert('✘ ' + r.msg, 'err');
  } catch(e) { showAlert('Network error: '+e.message,'err'); }
  setLoading('btnSchema', false);
}

async function createAdmin() {
  clearAlert();
  setLoading('btnAdmin', true);
  try {
    const r = await post({
      action:'create_admin',
      name:  document.getElementById('adminName').value,
      email: document.getElementById('adminEmail').value,
      pass:  document.getElementById('adminPass').value,
    });
    if (r.ok) {
      document.getElementById('doneEmail').textContent = document.getElementById('adminEmail').value;
      goStep(5);
    } else showAlert('✘ ' + r.msg, 'err');
  } catch(e) { showAlert('Network error: '+e.message,'err'); }
  setLoading('btnAdmin', false);
}
</script>
</body>
</html>
